<?php

namespace App\Console\Commands;

use App\Models\MpesaSTK;
use App\Services\Tuma\TumaClient;
use App\Services\Tuma\TumaPaymentSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Catches payments whose webhook never arrived and whose invoice page was closed.
 */
class ReconcilePayments extends Command
{
    private const FAILED_STATUSES = ['failed', 'cancelled', 'canceled', 'expired', 'rejected', 'declined'];

    protected $signature = 'payments:reconcile {--hours=48 : How far back to look}';

    protected $description = 'Recheck unconfirmed M-Pesa payments with Tuma';

    public function handle(TumaClient $tuma, TumaPaymentSync $sync): int
    {
        $confirmed = 0;
        $failed = 0;

        $payments = MpesaSTK::query()
            ->whereNotNull('order_id')
            ->where('order_id', '!=', '')
            ->whereBetween('created_at', [now()->subHours((int) $this->option('hours')), now()->subMinutes(2)])
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', self::FAILED_STATUSES))
            ->whereHas('invoice', fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'PAID'))
            // Recent payments are checked every run, older ones about once an hour.
            ->when(now()->minute >= 5, fn ($q) => $q->where('created_at', '>', now()->subHour()))
            ->orderBy('id')
            ->get();

        foreach ($payments as $payment) {
            try {
                $payment = $sync->sync($payment, $tuma->paymentStatus($payment->order_id));
                if (strtoupper((string) $payment->invoice?->status) === 'PAID') {
                    $confirmed++;
                }
            } catch (\Throwable $e) {
                $failed++;
                Log::warning('Payment recheck failed.', [
                    'mpesa_stk_id' => $payment->id,
                    'invoice_id' => $payment->invoice_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Checked: {$payments->count()}. Confirmed: {$confirmed}. Could not check: {$failed}.");

        return self::SUCCESS;
    }
}
