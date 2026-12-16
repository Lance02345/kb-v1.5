<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps "how long the ad is listed" (ads_duration, renewable for free) apart from
 * "how long it is promoted" (paid).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->date('promoted_until')->nullable()->index();
            $table->unsignedInteger('promotion_amount')->default(0);
        });

        // Promotions running now. A paid invoice is required: packages used to be applied without payment.
        DB::table('listings')
            ->join('packages', 'packages.id', '=', 'listings.package_id')
            ->where('packages.package_amount', '>', 0)
            ->where('listings.ads_duration', 'like', '____-__-__%')
            ->where('listings.ads_duration', '>=', now()->format('Y-m-d'))
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('invoices')
                ->whereColumn('invoices.listing_id', 'listings.id')
                ->whereColumn('invoices.package_id', 'listings.package_id')
                ->where('invoices.status', 'PAID'))
            ->select('listings.id', 'listings.ads_duration', 'packages.package_amount')
            ->get()
            ->each(function ($row) {
                [$year, $month, $day] = array_map('intval', explode('-', substr($row->ads_duration, 0, 10)));
                if (checkdate($month, $day, $year)) {
                    DB::table('listings')->where('id', $row->id)->update([
                        'promoted_until' => substr($row->ads_duration, 0, 10),
                        'promotion_amount' => $row->package_amount,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('listings', fn (Blueprint $table) => $table->dropColumn(['promoted_until', 'promotion_amount']));
    }
};
