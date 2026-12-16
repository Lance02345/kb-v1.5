<?php

namespace App\Services\Tuma;

use App\Exceptions\TumaPaymentException;
use App\Models\Invoice;
use App\Models\MpesaSTK;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class TumaClient
{
    /** Asks M-Pesa to prompt the customer. The result arrives later, at TumaWebhookController. */
    public function sendPrompt(Invoice $invoice, MpesaSTK $payment): array
    {
        $response = $this->send(fn (PendingRequest $http) => $http
            ->withHeaders(['Idempotency-Key' => "invoice-{$invoice->id}-payment-{$payment->id}-{$payment->created_at?->timestamp}"])
            ->post('/payments/stk-push', [
                'amount' => (int) round((float) $invoice->total),
                'phone' => $payment->phonenumber,
                'description' => 'Invoice #' . $invoice->id,
                'callback_url' => $this->callbackUrl($payment),
                'metadata' => ['invoice_id' => $invoice->id, 'payment_id' => $payment->id],
            ]));

        return $response;
    }

    public function paymentStatus(string $orderId): array
    {
        return $this->send(fn (PendingRequest $http) => $http->get('/pos/orders/' . rawurlencode($orderId) . '/payment-status'));
    }

    /** Returns 2547XXXXXXXX or 2541XXXXXXXX, or null when it is not a Kenyan mobile number. */
    public function normalizePhone(string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', $phone);

        return preg_match('/^(?:254)?0?([17]\d{8})$/', $digits, $match) ? '254' . $match[1] : null;
    }

    /** "ref" lets the result find its payment even when the reply to the prompt never reached us. */
    public function callbackUrl(MpesaSTK $payment): string
    {
        $url = (string) config('tuma.callback_url');

        return $url . (str_contains($url, '?') ? '&' : '?') . 'ref=' . $payment->id;
    }

    private function send(callable $request): array
    {
        // Accept the base URL with or without the trailing /api.
        $host = preg_replace('#/api$#', '', rtrim((string) config('tuma.base_url'), '/'));
        $key = (string) config('tuma.api_key');

        if ($host === '' || $key === '') {
            throw new TumaPaymentException('TUMA_BASE_URL or TUMA_API_KEY is not set.');
        }

        try {
            $response = $request(Http::baseUrl($host . '/api')
                ->withHeaders(['X-API-Key' => $key])
                ->acceptJson()
                ->withoutRedirecting()
                ->timeout(30));
        } catch (ConnectionException $e) {
            throw $this->unknownOutcome('Could not reach Nexura: ' . $e->getMessage());
        }

        return $this->handleResponse($response);
    }

    private function handleResponse(Response $response): array
    {
        $body = $response->json();

        if ($response->successful() && is_array($body) && ($body['success'] ?? true) !== false) {
            return $body;
        }

        $status = $response->status();
        $log = "Nexura request failed ({$status}): " . mb_substr($response->body(), 0, 1000);
        $wait = fn (int $default) => (int) (data_get($body, 'retry_after_seconds') ?: $response->header('Retry-After') ?: $default);

        throw match (true) {
            $status === 409 => new TumaPaymentException($log, "A prompt was just sent to this number. Check your phone, or wait {$wait(20)} seconds and try again.", 409),
            $status === 422 && data_get($body, 'errors.phone') !== null => new TumaPaymentException($log, 'That phone number was not accepted. Check it and try again.', 422),
            // A setup problem on our side, e.g. "Invalid credentials": nothing the customer can fix.
            $status === 422 && (data_get($body, 'errors') || preg_match('/credential|not (set up|configured)/i', (string) data_get($body, 'message'))) => new TumaPaymentException($log),
            $status === 422 => new TumaPaymentException($log, 'M-Pesa could not send the prompt. Check the phone number and try again, or contact us.', 422),
            $status === 429 => new TumaPaymentException($log, "Too many attempts. Wait {$wait(60)} seconds and try again.", 429),
            $status === 503 => new TumaPaymentException($log, "M-Pesa is busy. Wait {$wait(10)} seconds and try again.", 503),
            $status >= 500, $response->successful() && !is_array($body) => $this->unknownOutcome($log),
            // 401, 402, 403, 404, 423 and redirects: also our account or settings, not the customer.
            default => new TumaPaymentException($log),
        };
    }

    private function unknownOutcome(string $log): TumaPaymentException
    {
        return new TumaPaymentException(
            $log,
            'We could not confirm that the prompt was sent. If it appears on your phone, you can complete it. Otherwise wait 2 minutes and try again.',
            502,
            true
        );
    }
}
