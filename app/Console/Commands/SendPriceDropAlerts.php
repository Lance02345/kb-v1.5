<?php

namespace App\Console\Commands;

use App\Models\Favourites;
use App\Models\Listing;
use App\Support\JourneyMailer;
use Illuminate\Console\Command;

class SendPriceDropAlerts extends Command
{
    protected $signature = 'favourites:price-drops';

    protected $description = 'Email people when a car in their favourites gets cheaper';

    public function handle(): int
    {
        $emails = 0;

        Favourites::query()
            ->with(['user', 'vehicle.carmodel.carmake'])
            ->whereHas('user')
            ->whereHas('vehicle', fn ($q) => $q->fromActiveSellers())
            ->whereHas('vehicle.listing', fn ($q) => $q->whereIn('ads_status', Listing::LIVE_STATUSES))
            ->get()
            ->groupBy('user_id')
            ->each(function ($favourites) use (&$emails) {
                $drops = [];

                foreach ($favourites as $favourite) {
                    $price = (float) $favourite->vehicle->price;
                    if ($price <= 0) {
                        continue;
                    }

                    if ($favourite->last_seen_price !== null && $price < (float) $favourite->last_seen_price) {
                        $drops[] = $favourite;
                        continue;
                    }

                    // First sighting, unchanged or dearer: just remember the price.
                    $favourite->update(['last_seen_price' => $price]);
                }

                if (!$drops) {
                    return;
                }

                // If the email fails, prices are left as they were so the next run tries again.
                if (JourneyMailer::sendPriceDrops($favourites->first()->user, $drops)) {
                    $emails++;
                    foreach ($drops as $favourite) {
                        $favourite->update(['last_seen_price' => (float) $favourite->vehicle->price]);
                    }
                }
            });

        $this->info("Price-drop emails sent: {$emails}.");

        return self::SUCCESS;
    }
}
