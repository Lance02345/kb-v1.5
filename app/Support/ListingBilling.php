<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\Listing;
use App\Models\Package;
use App\Models\User;
use Carbon\Carbon;

class ListingBilling
{
    public static function createFreeForUser(int $userId, ?int $categoryId = null, ?int $cityId = null): array
    {
        $package = self::ensureFreePackage();
        $durationDays = self::getDurationDays($package);

        $listing = Listing::create([
            'ads_status' => 'Approved',
            'ads_featured' => '0',
            'ads_duration' => Carbon::now()->addDays($durationDays)->format('Y-m-d'),
            'category_id' => $categoryId,
            'city_id' => $cityId,
            'package_id' => $package->id,
            'user_id' => $userId,
        ]);

        $invoice = self::createFreeInvoiceForListing($listing, $package, $userId);

        return [
            'package' => $package,
            'listing' => $listing,
            'invoice' => $invoice,
        ];
    }

    public static function applyFreePackageToListing(Listing $listing): array
    {
        $package = self::ensureFreePackage();
        $durationDays = self::getDurationDays($package);

        $listing->ads_status = 'Approved';
        $listing->ads_featured = '0';
        $listing->package_id = $package->id;
        $listing->ads_duration = Carbon::now()->addDays($durationDays)->format('Y-m-d');
        $listing->save();

        $invoice = self::createFreeInvoiceForListing($listing, $package, (int) $listing->user_id);

        return [
            'package' => $package,
            'listing' => $listing->refresh(),
            'invoice' => $invoice,
        ];
    }

    /**
     * Apply an invoice's package to its listing. Call only when the invoice becomes PAID.
     */
    public static function activateInvoicePackage(Invoice $invoice): void
    {
        $listing = $invoice->listing;
        $package = $invoice->package;

        if (!$listing || !$package) {
            return;
        }

        $days = self::getDurationDays($package);
        $price = (int) $package->package_amount;

        if ($price > 0) {
            self::promote($listing, $price, $days);
        }

        if ($price > 0 || !$listing->promotedUntil()) {
            $listing->package_id = $package->id;
        }

        // Listed at least as long as promised, and never shorter than before.
        $listing->ads_duration = collect([$listing->endDate(), $listing->promoted_until, Carbon::today()->addDays($days)])
            ->filter()
            ->max()
            ->format('Y-m-d');
        if ($listing->isExpired()) {
            $listing->ads_status = 'Approved';
        }
        $listing->save();
    }

    /**
     * Buying again while promoted never wastes paid days. The higher price sets the rank, and days
     * bought at a lower price count in proportion: 20 days left at 1,000 are worth 4 days at 5,000.
     */
    private static function promote(Listing $listing, int $price, int $days): void
    {
        $today = Carbon::today();
        $daysLeft = $listing->promoted_until?->gt($today) ? (int) $today->diffInDays($listing->promoted_until) : 0;
        $rank = $daysLeft > 0 ? max($price, (int) $listing->promotion_amount) : $price;
        $total = $days * $price / $rank + $daysLeft * (int) $listing->promotion_amount / $rank;

        $listing->promotion_amount = $rank;
        $listing->promoted_until = $today->copy()->addDays((int) ceil(round($total, 6)));
    }

    private static function ensureFreePackage(): Package
    {
        return Package::firstOrCreate(
            ['package_name' => 'Free Plan'],
            [
                'package_amount' => 0,
                'package_duration' => 30,
                'package_featured' => null,
                'description' => 'Free package for non-vehicle listings.',
            ]
        );
    }

    private static function getDurationDays(Package $package): int
    {
        return max(1, (int) ($package->package_duration ?: 30));
    }

    private static function createFreeInvoiceForListing(Listing $listing, Package $package, int $userId): Invoice
    {
        $user = User::find($userId);

        return Invoice::create([
            'bill_to' => $user?->name,
            'generate_date' => Carbon::today()->format('Y-m-d'),
            'due_date' => Carbon::today()->format('Y-m-d'),
            'subtotal' => 0,
            'tax' => 0,
            'total' => 0,
            'paid' => 1,
            'status' => 'PAID',
            'user_id' => $userId,
            'package_id' => $package->id,
            'listing_id' => $listing->id,
        ]);
    }
}
