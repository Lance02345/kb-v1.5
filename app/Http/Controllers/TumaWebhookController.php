<?php

namespace App\Http\Controllers;

use App\Models\MpesaSTK;
use App\Services\Tuma\TumaPaymentSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Receives payment results from Nexura. Format: https://icrow.nexuracares.xyz/docs/webhooks
 */
class TumaWebhookController extends Controller
{
    private const MAX_AGE_SECONDS = 300;

    public function __invoke(Request $request, TumaPaymentSync $sync)
    {
        if ($problem = $this->signatureProblem($request)) {
            Log::warning('Payment webhook rejected.', ['reason' => $problem, 'ip' => $request->ip()]);

            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $payload = json_decode($request->getContent(), true);
        $event = is_array($payload) ? ($payload['event'] ?? null) : null;

        if (!is_array($event)) {
            Log::warning('Payment webhook had no event.');

            return response()->json(['message' => 'Event missing'], 400);
        }

        $context = [
            'delivery' => $request->header('X-Nexura-Delivery'),
            'status' => $event['status'] ?? null,
            'merchant_request_id' => $event['merchant_request_id'] ?? null,
            'result_code' => $event['result_code'] ?? null,
            'receipt' => $event['mpesa_receipt_number'] ?? null,
            'ref' => $request->query('ref'),
        ];

        // "Send test event" in Developer Studio. Never money.
        if (($payload['source'] ?? null) !== 'nexura.tuma.webhook' || str_starts_with((string) ($event['payment_id'] ?? ''), 'TEST-')) {
            Log::info('Payment webhook test event received.', $context);

            return response()->json(['success' => true, 'test' => true]);
        }

        $deliveryKey = 'nexura-delivery:' . sha1((string) $context['delivery']);
        if ($context['delivery'] && Cache::has($deliveryKey)) {
            return response()->json(['success' => true, 'duplicate' => true]);
        }

        $payment = $this->findPayment($event, $request->query('ref'));

        if ($payment) {
            $sync->sync($payment, $payload, true);
            Log::info('Payment webhook applied.', $context + ['mpesa_stk_id' => $payment->id, 'invoice_id' => $payment->invoice_id]);
        } else {
            Log::error('Payment webhook matches no payment on this site. Check it in Nexura.', $context);
        }

        // Only remembered once handled, so a crash above is retried by Nexura.
        if ($context['delivery']) {
            Cache::put($deliveryKey, true, now()->addDay());
        }

        return response()->json(['success' => true]);
    }

    private function signatureProblem(Request $request): ?string
    {
        $key = (string) config('tuma.api_key');
        $timestamp = (string) $request->header('X-Nexura-Timestamp');
        $signature = (string) $request->header('X-Nexura-Signature-V2');

        return match (true) {
            $key === '' => 'TUMA_API_KEY is not set',
            $signature === '' => 'no signature',
            !ctype_digit($timestamp) || abs(now()->timestamp - (int) $timestamp) > self::MAX_AGE_SECONDS => 'old or missing timestamp',
            !hash_equals(hash_hmac('sha256', $timestamp . '.' . $request->getContent(), $key), $signature) => 'wrong signature',
            default => null,
        };
    }

    private function findPayment(array $event, mixed $ref): ?MpesaSTK
    {
        foreach (['merchant_request_id', 'checkout_request_id'] as $column) {
            $id = $event[$column] ?? null;
            if (is_scalar($id) && (string) $id !== '' && $payment = MpesaSTK::where($column, (string) $id)->latest('id')->first()) {
                return $payment;
            }
        }

        // The reply to the prompt was lost, so no Nexura ID was saved. The ref is not covered by
        // the signature, so it may only fill that gap, never redirect a known payment.
        if (is_string($ref) && ctype_digit($ref)) {
            return MpesaSTK::whereKey($ref)->whereNull('merchant_request_id')->whereNull('checkout_request_id')->first();
        }

        return null;
    }
}
