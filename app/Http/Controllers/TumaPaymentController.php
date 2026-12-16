<?php

namespace App\Http\Controllers;

use App\Exceptions\TumaPaymentException;
use App\Models\Invoice;
use App\Models\MpesaSTK;
use App\Services\Tuma\TumaClient;
use App\Services\Tuma\TumaPaymentSync;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class TumaPaymentController extends Controller
{
    public function __construct(
        protected TumaClient $tuma,
        protected TumaPaymentSync $sync
    )
    {
    }

    public function store(Request $request, Invoice $invoice)
    {
        abort_if((int) $invoice->user_id !== (int) auth()->id(), 403);

        if (strtoupper((string) $invoice->status) === 'PAID') {
            return response()->json(['message' => 'Invoice is already paid.'], 409);
        }

        if (strtoupper((string) $invoice->status) === 'CANCELLED') {
            return response()->json(['message' => 'This invoice was cancelled. Choose the package again to get a new one.'], 409);
        }

        $request->validate(['phone' => ['required', 'string', 'max:30']]);
        $phone = $this->tuma->normalizePhone($request->input('phone'));

        if ($phone === null) {
            return response()->json(['message' => 'Enter a Safaricom number such as 0712345678.'], 422);
        }

        // One prompt at a time per invoice, so a double click cannot charge twice.
        $lock = "stk-prompt:{$invoice->id}";
        if (!Cache::add($lock, true, 20)) {
            return response()->json(['message' => 'A prompt was just sent. Check your phone, or wait a moment and try again.'], 409);
        }

        try {
            // Saved before sending, so the result always has a payment to land on.
            $payment = MpesaSTK::create([
                'invoice_id' => $invoice->id,
                'amount' => $invoice->total,
                'phonenumber' => $phone,
                'status' => 'pending',
                'customer_name' => $invoice->user?->name,
            ]);

            $result = $this->tuma->sendPrompt($invoice, $payment);

            // Only the IDs: a very fast webhook may already have saved the result on this row.
            $payment->update(array_filter([
                'merchant_request_id' => data_get($result, 'merchant_request_id'),
                'checkout_request_id' => data_get($result, 'checkout_request_id'),
                'order_id' => data_get($result, 'order_id'),
            ]));

            if (empty($payment->merchant_request_id)) {
                Log::warning('STK reply had no merchant_request_id.', ['mpesa_stk_id' => $payment->id, 'keys' => array_keys($result)]);
            }

            return response()->json(['message' => 'STK prompt sent. Complete the payment on your phone.']);
        } catch (TumaPaymentException $exception) {
            Log::error('STK prompt failed.', [
                'invoice_id' => $invoice->id,
                'mpesa_stk_id' => $payment->id,
                'error' => $exception->getMessage(),
            ]);

            if ($exception->promptMayHaveBeenSent) {
                Cache::put($lock, true, 120);
            } else {
                $payment->update(['status' => 'failed']);
                Cache::forget($lock);
            }

            return response()->json(['message' => $exception->customerMessage], $exception->httpStatus);
        } catch (Throwable $exception) {
            Log::error('Unexpected error during STK initiation.', [
                'exception' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'invoice_id' => $invoice->id,
            ]);

            return response()->json(['message' => 'An unexpected error occurred. If a prompt appears on your phone, you can complete it. Otherwise try again in a minute.'], 500);
        }
    }

    public function status(Invoice $invoice)
    {
        abort_if((int) $invoice->user_id !== (int) auth()->id(), 403);

        try {
            $payment = MpesaSTK::where('invoice_id', $invoice->id)->latest('id')->first();

            if (!$payment) {
                return response()->json([
                    'status' => strtolower((string) $invoice->status),
                    'invoice_status' => strtoupper((string) $invoice->status),
                    'paid' => strtoupper((string) $invoice->status) === 'PAID',
                    'message' => 'No payment request has been initiated for this invoice.',
                ], 404);
            }

            $syncError = null;

            if (!empty($payment->order_id) && strtoupper((string) $invoice->status) !== 'PAID') {
                try {
                    $remote = $this->tuma->paymentStatus($payment->order_id);
                    $payment = $this->sync->sync($payment, $remote);
                    $invoice->refresh();
                } catch (TumaPaymentException $exception) {
                    Log::warning('Tuma payment status sync failed.', [
                        'invoice_id' => $invoice->id,
                        'order_id' => $payment->order_id,
                        'error' => $exception->getMessage(),
                    ]);
                    $syncError = 'Payment request sent. Waiting for confirmation from M-Pesa.';
                    $payment->refresh();
                } catch (ModelNotFoundException $exception) {
                    Log::warning('Related model not found during payment status check.', [
                        'invoice_id' => $invoice->id,
                        'order_id' => $payment->order_id,
                        'error' => $exception->getMessage(),
                    ]);
                    $syncError = 'Payment request sent. Waiting for confirmation from M-Pesa.';
                    $payment->refresh();
                } catch (Throwable $exception) {
                    Log::error('Unexpected error during payment status sync.', [
                        'invoice_id' => $invoice->id,
                        'order_id' => $payment->order_id,
                        'exception' => $exception->getMessage(),
                        'file' => $exception->getFile(),
                        'line' => $exception->getLine(),
                    ]);
                    $syncError = 'Payment request sent. Waiting for confirmation from M-Pesa.';
                    $payment->refresh();
                }
            }

            $paid = strtoupper((string) $invoice->status) === 'PAID';
            $failed = !$paid && strtolower((string) $payment->status) === 'failed';

            return response()->json([
                'failed' => $failed,
                'status' => strtolower((string) ($payment->status ?? $invoice->status)),
                'invoice_status' => strtoupper((string) $invoice->status),
                'paid' => strtoupper((string) $invoice->status) === 'PAID',
                'order_id' => $payment->order_id,
                'payment_id' => $payment->payment_id,
                'checkout_request_id' => $payment->checkout_request_id,
                'mpesa_receipt_number' => $payment->mpesa_receipt_number,
                'message' => match (true) {
                    $paid => 'Payment confirmed.',
                    $failed => $this->failureMessage($payment->result_code),
                    default => $syncError ?: 'Waiting for payment confirmation.',
                },
            ]);
        } catch (ModelNotFoundException $exception) {
            Log::error('Invoice or related model not found during status check.', [
                'exception' => $exception->getMessage(),
                'user_id' => auth()->id(),
            ]);
            return response()->json([
                'status' => 'pending',
                'invoice_status' => 'PENDING',
                'paid' => false,
                'message' => 'Payment request sent. Waiting for confirmation from M-Pesa.',
            ], 200);
        } catch (Throwable $exception) {
            Log::error('Unexpected error during payment status check.', [
                'exception' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'user_id' => auth()->id(),
            ]);
            return response()->json([
                'status' => 'pending',
                'invoice_status' => 'PENDING',
                'paid' => false,
                'message' => 'Payment request sent. Waiting for confirmation from M-Pesa.',
            ], 200);
        }
    }

    /** Standard M-Pesa result codes. */
    private function failureMessage(?string $code): string
    {
        return match ($code) {
            '1' => 'The M-Pesa balance was not enough. You were not charged.',
            '1032' => 'The payment was cancelled on the phone. You were not charged.',
            '1037' => 'The phone did not respond in time. Check it is on and try again.',
            '2001' => 'The M-Pesa PIN was wrong. Please try again.',
            default => 'The payment did not go through. Please try again.',
        };
    }
}
