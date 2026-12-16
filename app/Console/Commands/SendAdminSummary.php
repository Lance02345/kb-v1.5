<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\Listing;
use App\Models\MpesaSTK;
use App\Models\User;
use App\Support\JourneyMailer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SendAdminSummary extends Command
{
    protected $signature = 'admin:daily-summary';

    protected $description = 'Email admins what happened on the site in the last 24 hours';

    public function handle(): int
    {
        $since = now()->subDay();
        $cars = fn () => Listing::query()->whereHas('vehicles');
        $paid = Invoice::where('status', 'PAID')->where('total', '>', 0)->where('updated_at', '>=', $since);

        $details = [
            'New users' => (string) User::where('created_at', '>=', $since)->count(),
            'New cars listed' => (string) $cars()->where('created_at', '>=', $since)->count(),
            'Cars waiting for review' => (string) $cars()->where('ads_status', 'Pending')->count(),
            'Live cars' => (string) $cars()->fromActiveSellers()->whereIn('ads_status', Listing::LIVE_STATUSES)->count(),
            'Invoices paid' => $paid->count() . ' (Ksh ' . number_format((float) $paid->sum('total')) . ')',
            'Invoices unpaid' => (string) Invoice::where('status', 'UNPAID')->where('total', '>', 0)->count(),
            // No result after 30 minutes, or money received but the invoice is still unpaid.
            'M-Pesa payments to check in Nexura' => (string) MpesaSTK::whereBetween('created_at', [$since, now()->subMinutes(30)])
                ->whereIn('status', ['pending', 'completed'])
                ->whereHas('invoice', fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'PAID'))
                ->count(),
            'Emails that failed' => (string) ((int) Cache::get(JourneyMailer::failureKey(now())) + (int) Cache::get(JourneyMailer::failureKey($since))),
        ];

        $recipients = array_filter(array_map('trim', explode(',', (string) config('automation.summary_email'))))
            ?: User::whereHas('roles', fn ($q) => $q->where('roles.id', 1))->pluck('email')->all();

        $sent = collect($recipients)->filter(fn ($email) => JourneyMailer::sendAdminSummary($email, $details))->count();
        $this->info("Admin summaries sent: {$sent}.");

        return self::SUCCESS;
    }
}
