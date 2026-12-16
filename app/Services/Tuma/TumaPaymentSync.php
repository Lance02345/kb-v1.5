<?php

namespace App\Services\Tuma;

use App\Models\Invoice;
use App\Models\MpesaSTK;
use App\Support\JourneyMailer;
use App\Support\ListingBilling;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TumaPaymentSync
{
    // Innermost first: an outer "status" may only say that the API request itself succeeded.
    private const STATUS_KEYS = [
        'event.status',
        'response.data.payment_status',
        'data.payment_status',
        'payment_status',
        'response.data.status',
        'data.status',
        'status',
        'Body.stkCallback.ResultDesc',
    ];

    private const NOT_PAID_STATUSES = ['pending', 'processing', 'initiated', 'queued', 'failed', 'cancelled', 'canceled', 'expired', 'rejected', 'declined'];

    /** @param bool $emailLater send emails after the HTTP response, for callers that must reply quickly */
    public function sync(MpesaSTK $mpesa, array $payload, bool $emailLater = false): MpesaSTK
    {
        // Results can arrive out of order. Money received is never undone by a late "pending" or "failed".
        if ($this->isSuccessfulPayment($mpesa->payload ?? [], $mpesa->status) && !$this->isSuccessfulPayment($payload)) {
            return $mpesa;
        }

        $status = $this->extract($payload, self::STATUS_KEYS, $mpesa->status);

        $mpesa->fill([
            'status' => $status,
            'payment_id' => $this->extract($payload, ['event.payment_id', 'payment_id', 'data.payment_id', 'response.data.payment_id'], $mpesa->payment_id),
            'amount' => $this->extract($payload, ['event.amount', 'amount', 'data.amount', 'response.data.amount'], $this->callbackMetadataValue($payload, ['Amount']) ?? $mpesa->amount),
            'mpesa_receipt_number' => $this->extract($payload, ['event.mpesa_receipt_number', 'mpesa_receipt_number', 'data.mpesa_receipt_number', 'response.data.mpesa_receipt_number'], $this->callbackMetadataValue($payload, ['MpesaReceiptNumber']) ?? $mpesa->mpesa_receipt_number),
            'transaction_date' => $this->extract($payload, ['event.received_at', 'transaction_date', 'data.transaction_date', 'response.data.transaction_date'], $this->callbackMetadataValue($payload, ['TransactionDate']) ?? $mpesa->transaction_date),
            'phonenumber' => $this->extract($payload, ['phone_number', 'data.phone_number', 'response.data.phone_number'], $this->callbackMetadataValue($payload, ['PhoneNumber']) ?? $mpesa->phonenumber),
            'merchant_request_id' => $mpesa->merchant_request_id ?: data_get($payload, 'event.merchant_request_id'),
            'checkout_request_id' => $mpesa->checkout_request_id ?: data_get($payload, 'event.checkout_request_id'),
            'result_code' => data_get($payload, 'event.result_code') ?? $mpesa->result_code,
            'result_desc' => mb_substr((string) (data_get($payload, 'event.failure_reason') ?? data_get($payload, 'event.result_description') ?? $mpesa->result_desc), 0, 255) ?: null,
            'payload' => $payload ?: $mpesa->payload,
        ]);
        $mpesa->save();

        $this->markInvoiceAsPaid($mpesa, $emailLater);

        return $mpesa->fresh();
    }

    public function markInvoiceAsPaid(MpesaSTK $mpesa, bool $emailLater = false): void
    {
        $invoice = $mpesa->invoice;

        if (!$invoice) {
            return;
        }

        if (!$this->isSuccessfulPayment($mpesa->payload ?? [], $mpesa->status)) {
            return;
        }

        if ($mpesa->amount !== null && (float) $mpesa->amount < round((float) $invoice->total)) {
            Log::error('M-Pesa payment is less than the invoice total. Invoice left unpaid for an admin to check.', [
                'mpesa_stk_id' => $mpesa->id,
                'invoice_id' => $invoice->id,
                'received' => $mpesa->amount,
                'expected' => $invoice->total,
            ]);

            return;
        }

        $previousStatus = strtoupper((string) $invoice->status);

        $emails = [];

        // Together, so that an error half way leaves the invoice unpaid and Nexura's retry can finish it.
        DB::transaction(function () use ($mpesa, $invoice, $previousStatus, &$emails) {
            // The webhook, the invoice page and payments:reconcile can all report the same payment
            // at once. Only the one that changes the row carries on, so nothing is applied twice.
            $changed = Invoice::whereKey($invoice->id)
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'PAID'))
                ->update([
                    'status' => 'PAID',
                    'paid' => max((float) $invoice->paid, (float) ($mpesa->amount ?? $invoice->total)),
                ]);
            $invoice->refresh();

            if ($changed === 0) {
                return;
            }

            ListingBilling::activateInvoicePackage($invoice);
            $emails[] = fn () => JourneyMailer::sendInvoiceStatusUpdated($invoice, $previousStatus ?: null);

            $listing = $invoice->listing;

            // A car held for review stays held until an admin approves it.
            if ($listing && empty($listing->review_reason) && !in_array(strtolower((string) $listing->ads_status), ['approved', 'active', 'sold'], true)) {
                $oldStatus = $listing->ads_status;
                $listing->ads_status = 'Approved';
                $listing->save();
                $emails[] = fn () => JourneyMailer::sendListingStatusUpdated($listing, $oldStatus);
            }
        });

        if ($emails === []) {
            return;
        }

        Log::info('Invoice status transitioned to PAID.', [
            'invoice_id' => $invoice->id,
            'previous_status' => $previousStatus,
            'mpesa_receipt_number' => $mpesa->mpesa_receipt_number,
            'amount' => $mpesa->amount ?? $invoice->total,
            'user_id' => $invoice->user_id,
        ]);

        foreach ($emails as $send) {
            $emailLater ? app()->terminating($send) : $send();
        }
    }

    protected function isSuccessfulPayment(array $payload, mixed $fallbackStatus = null): bool
    {
        // Nexura webhook: the docs say to decide on event.status alone.
        if (is_array($payload['event'] ?? null)) {
            return strtolower((string) ($payload['event']['status'] ?? '')) === 'completed';
        }

        $reportedStatus = strtolower((string) $this->extract($payload, self::STATUS_KEYS));
        if (in_array($reportedStatus, self::NOT_PAID_STATUSES, true)) {
            return false;
        }

        $status = $reportedStatus !== '' ? $reportedStatus : strtolower((string) $fallbackStatus);

        if (in_array($status, ['completed', 'paid', 'success', 'successful', 'succeeded'], true)) {
            return true;
        }

        $resultCode = $this->extract($payload, [
            'result_code',
            'data.result_code',
            'response.data.result_code',
            'Body.stkCallback.ResultCode',
        ]);

        // is_numeric first: (int) would turn any text into 0, which means "paid".
        return is_numeric($resultCode) && (int) $resultCode === 0;
    }

    protected function extract(array $payload, array $keys, mixed $default = null): mixed
    {
        foreach ($keys as $key) {
            $value = data_get($payload, $key);
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return $default;
    }

    protected function callbackMetadataValue(array $payload, array $names): mixed
    {
        $items = data_get($payload, 'Body.stkCallback.CallbackMetadata.Item', []);

        if (!is_array($items)) {
            return null;
        }

        foreach ($items as $item) {
            $name = (string) data_get($item, 'Name');
            if (in_array($name, $names, true)) {
                $value = data_get($item, 'Value');
                if ($value !== null && $value !== '') {
                    return $value;
                }
            }
        }

        return null;
    }
}
