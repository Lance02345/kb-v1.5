<?php

namespace App\Console\Commands;

use App\Models\Listing;
use App\Support\JourneyMailer;
use Carbon\Carbon;
use Illuminate\Console\Command;

class ExpireListings extends Command
{
    /** A car this many days past its end date was missed by earlier runs, so its seller may not have been warned. */
    private const MISSED_AFTER_DAYS = 3;

    /** Long enough for journey:send-reminders to email the seller before the new end date. */
    private const NOTICE_DAYS = 14;

    protected $signature = 'listings:expire {--dry-run : Show what would change without changing anything}';

    protected $description = 'Take down vehicle listings whose end date has passed';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $today = Carbon::today();
        $expired = 0;
        $noticed = 0;

        // Only cars: parts, garages and events have no renew button and don't hide by status.
        Listing::query()
            ->with('user')
            ->whereIn('ads_status', Listing::LIVE_STATUSES)
            ->whereHas('vehicles')
            ->chunkById(100, function ($listings) use ($dryRun, $today, &$expired, &$noticed) {
                foreach ($listings as $listing) {
                    $endDate = $listing->endDate();

                    if ($endDate && $endDate->gte($today)) {
                        continue;
                    }

                    // Nothing expired before this command existed, so overdue cars get notice first.
                    $giveNotice = !$endDate || $endDate->lt($today->copy()->subDays(self::MISSED_AFTER_DAYS));
                    $changes = $giveNotice
                        ? ['ads_duration' => $today->copy()->addDays(self::NOTICE_DAYS)->format('Y-m-d')]
                        : ['ads_status' => 'Expired'];

                    if (!$dryRun && !$this->applyIfUnchanged($listing, $changes)) {
                        continue;
                    }

                    if ($giveNotice) {
                        $noticed++;
                        continue;
                    }

                    $expired++;
                    if (!$dryRun) {
                        JourneyMailer::sendListingExpired($listing->refresh());
                    }
                }
            });

        $this->info(($dryRun ? '[dry run] ' : '') . "Expired: {$expired}. Given " . self::NOTICE_DAYS . " days' notice: {$noticed}.");

        return self::SUCCESS;
    }

    /** Skips the listing if the seller renewed or sold it while this command was running. */
    private function applyIfUnchanged(Listing $listing, array $changes): bool
    {
        return Listing::whereKey($listing->id)
            ->where('ads_status', $listing->ads_status)
            ->where('ads_duration', $listing->ads_duration)
            ->update($changes) === 1;
    }
}
