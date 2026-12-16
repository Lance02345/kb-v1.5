<?php

namespace App\Console\Commands;

use App\Models\Listing;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\JourneyMailer;
use Illuminate\Console\Command;

class SendSellerReports extends Command
{
    private const MAX_CARS_PER_EMAIL = 10;

    protected $signature = 'sellers:weekly-report';

    protected $description = 'Email sellers the views on their live cars and one tip for each';

    public function handle(): int
    {
        $sent = 0;

        User::query()
            ->whereNull('updates_opted_out_at')
            ->whereHas('listing', fn ($q) => $q->whereIn('ads_status', Listing::LIVE_STATUSES)->whereHas('vehicles'))
            ->chunkById(100, function ($sellers) use (&$sent) {
                foreach ($sellers as $seller) {
                    $vehicles = Vehicle::query()
                        ->with('carmodel.carmake')
                        ->whereHas('listing', fn ($q) => $q->where('user_id', $seller->id)->whereIn('ads_status', Listing::LIVE_STATUSES))
                        ->orderByDesc('views')
                        ->get();

                    $lines = [];
                    foreach ($vehicles->take(self::MAX_CARS_PER_EMAIL) as $vehicle) {
                        $lines[$vehicle->label() . ' (#' . $vehicle->listing_id . ')'] = $this->summary($vehicle);
                    }

                    if (JourneyMailer::sendWeeklyReport($seller, $lines, $vehicles->count())) {
                        $sent++;
                        foreach ($vehicles as $vehicle) {
                            Vehicle::whereKey($vehicle->id)->update(['views_last_report' => (int) $vehicle->views]);
                        }
                    }
                }
            });

        $this->info("Seller reports sent: {$sent}.");

        return self::SUCCESS;
    }

    private function summary(Vehicle $vehicle): string
    {
        $total = (int) $vehicle->views;
        $text = $vehicle->views_last_report === null
            ? "{$total} views so far"
            : max(0, $total - $vehicle->views_last_report) . " new views, {$total} in total";

        return $text . match (true) {
            (float) $vehicle->price <= 0 => '. Tip: add a price.',
            $vehicle->photoCount() < 6 => '. Tip: add more photos.',
            mb_strlen(trim(strip_tags((string) $vehicle->description))) < 80 => '. Tip: write a fuller description.',
            $total < 20 => '. Tip: boost it to reach more buyers.',
            default => '.',
        };
    }
}
