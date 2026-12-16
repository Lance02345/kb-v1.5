<?php

namespace App\Console\Commands;

use App\Models\Listing;
use App\Support\JourneyMailer;
use Illuminate\Console\Command;

class AskIfAvailable extends Command
{
    private const ASK_EVERY_DAYS = 21;

    protected $signature = 'listings:ask-available {--limit=50 : Most emails to send in one run}';

    protected $description = 'Ask sellers whether cars listed for a while are still for sale';

    public function handle(): int
    {
        $sent = 0;
        $cutoff = now()->subDays(self::ASK_EVERY_DAYS);

        // The limit spreads the backlog of old cars over several days.
        $listings = Listing::query()
            ->with(['user', 'vehicles.carmodel.carmake'])
            ->whereIn('ads_status', Listing::LIVE_STATUSES)
            ->whereHas('vehicles')
            ->whereHas('user', fn ($q) => $q->whereNull('updates_opted_out_at')->whereNull('blocked_at'))
            ->where('created_at', '<=', $cutoff)
            ->where(fn ($q) => $q->whereNull('availability_asked_at')->orWhere('availability_asked_at', '<=', $cutoff))
            ->orderBy('created_at')
            ->limit((int) $this->option('limit'))
            ->get();

        foreach ($listings as $listing) {
            if (JourneyMailer::sendAvailabilityCheck($listing)) {
                $sent++;
                // Query builder, so updated_at isn't touched by an email.
                Listing::query()->toBase()->where('id', $listing->id)->update(['availability_asked_at' => now()]);
            }
        }

        $this->info("Availability emails sent: {$sent}.");

        return self::SUCCESS;
    }
}
