<?php

namespace App\Support;

use App\Models\Listing;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Holds cars that look like scams for an admin to check. Everything else goes live as usual.
 */
class ListingReview
{
    private const MIN_SIMILAR_CARS = 5;

    /** Returns true when the car was held. Never throws: a broken check must not stop a seller. */
    public static function check(Listing $listing, Vehicle $vehicle, Request $request): bool
    {
        try {
            $reasons = array_filter([
                self::priceReason($vehicle),
                self::descriptionReason($listing, $vehicle),
                self::photoReason($listing, $vehicle, $request),
            ]);

            if (!$reasons) {
                return false;
            }

            $listing->review_reason = implode(' ', $reasons);
            if (strtolower((string) $listing->ads_status) !== 'sold') {
                $listing->ads_status = 'Pending';
            }
            $listing->save();

            return true;
        } catch (\Throwable $e) {
            report($e);
            $listing->refresh();

            return false;
        }
    }

    private static function priceReason(Vehicle $vehicle): ?string
    {
        $price = (float) $vehicle->price;

        if ($price < config('automation.review_min_price')) {
            return 'Price is very low.';
        }
        if ($price > config('automation.review_max_price')) {
            return 'Price is very high.';
        }
        if (!$vehicle->model_id) {
            return null;
        }

        $prices = Vehicle::query()
            ->fromActiveSellers()
            ->where('model_id', $vehicle->model_id)
            ->where('id', '!=', $vehicle->id)
            ->whereHas('listing', fn ($q) => $q->whereIn('ads_status', Listing::LIVE_STATUSES))
            ->latest('id')
            ->limit(200)
            ->pluck('price')
            ->map(fn ($value) => (float) $value)
            ->filter();

        if ($prices->count() < self::MIN_SIMILAR_CARS) {
            return null;
        }

        $typical = $prices->median();
        if ($price < $typical * 0.3 || $price > $typical * 5) {
            return 'Price is far from similar cars (typically Ksh ' . number_format($typical) . ').';
        }

        return null;
    }

    private static function descriptionReason(Listing $listing, Vehicle $vehicle): ?string
    {
        if (mb_strlen(trim(strip_tags((string) $vehicle->description))) < 60) {
            return null;
        }

        $copy = Vehicle::query()
            ->where('description', $vehicle->description)
            ->whereHas('listing', fn ($q) => $q->where('user_id', '!=', $listing->user_id))
            ->value('listing_id');

        return $copy ? "Same description as another seller's listing #{$copy}." : null;
    }

    private static function photoReason(Listing $listing, Vehicle $vehicle, Request $request): ?string
    {
        // Hash the uploaded files: the stored copies are resized and watermarked.
        $hashes = collect($request->allFiles())
            ->filter(fn ($file) => $file instanceof UploadedFile && is_file($file->getPathname()))
            ->map(fn ($file) => sha1_file($file->getPathname()))
            ->unique()
            ->values();

        if ($hashes->isEmpty()) {
            return null;
        }

        $copy = DB::table('vehicle_photo_hashes')
            ->join('vehicles', 'vehicles.id', '=', 'vehicle_photo_hashes.vehicle_id')
            ->join('listings', 'listings.id', '=', 'vehicles.listing_id')
            ->whereIn('vehicle_photo_hashes.hash', $hashes)
            ->where('listings.user_id', '!=', $listing->user_id)
            ->value('listings.id');

        DB::table('vehicle_photo_hashes')->insert(
            $hashes->map(fn ($hash) => ['vehicle_id' => $vehicle->id, 'hash' => $hash])->all()
        );

        return $copy ? "Same photo as another seller's listing #{$copy}." : null;
    }
}
