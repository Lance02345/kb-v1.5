<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\MpesaSTK;
use App\Support\JourneyMailer;
use Illuminate\Console\Command;

class FollowUpInvoices extends Command
{
    private const REMIND_AFTER_DAYS = 2;
    private const CANCEL_AFTER_DAYS = 7;
    /** Older invoices are left as they are, so the first run doesn't rewrite your history. */
    private const IGNORE_AFTER_DAYS = 30;

    protected $signature = 'invoices:follow-up';

    protected $description = 'Remind about overdue invoices once, then cancel them';

    public function handle(): int
    {
        $unpaid = fn () => Invoice::query()->with('user')->where('status', 'UNPAID')->where('total', '>', 0);

        $reminders = $unpaid()->whereDate('due_date', today()->subDays(self::REMIND_AFTER_DAYS))->get();
        foreach ($reminders as $invoice) {
            JourneyMailer::sendInvoiceOverdue($invoice, self::CANCEL_AFTER_DAYS - self::REMIND_AFTER_DAYS);
        }

        $cancelled = 0;
        $overdue = $unpaid()
            ->whereDate('due_date', '<=', today()->subDays(self::CANCEL_AFTER_DAYS))
            ->whereDate('due_date', '>=', today()->subDays(self::IGNORE_AFTER_DAYS))
            ->get();

        foreach ($overdue as $invoice) {
            // A payment may still be on its way; payments:reconcile checks for 48 hours.
            if (MpesaSTK::where('invoice_id', $invoice->id)->where('created_at', '>', now()->subHours(48))->exists()) {
                continue;
            }

            if (Invoice::whereKey($invoice->id)->where('status', 'UNPAID')->update(['status' => 'CANCELLED'])) {
                $cancelled++;
                JourneyMailer::sendInvoiceStatusUpdated($invoice->refresh(), 'UNPAID');
            }
        }

        $this->info("Overdue reminders: {$reminders->count()}. Cancelled: {$cancelled}.");

        return self::SUCCESS;
    }
}
