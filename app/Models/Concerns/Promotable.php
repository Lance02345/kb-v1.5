<?php

namespace App\Models\Concerns;

use App\Models\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** For items that belong to a listing and can be promoted with a paid package. */
trait Promotable
{
    public function promotedUntil(): ?Carbon
    {
        return $this->listing?->promotedUntil();
    }

    /** Paid promotions first, highest price at the top. Then ads an admin marked as featured. */
    public function scopePromotedFirst(Builder $query): Builder
    {
        return $query->with('listing')->orderByDesc(
            Listing::query()
                ->whereColumn('listings.id', $this->qualifyColumn('listing_id'))
                ->whereIn('listings.ads_status', Listing::LIVE_STATUSES)
                ->selectRaw(
                    "CASE WHEN listings.promoted_until >= ? THEN listings.promotion_amount + 1
                          WHEN listings.ads_featured IN ('1', 'yes', 'Featured') THEN 1
                          ELSE 0 END",
                    [Carbon::today()->format('Y-m-d')]
                )
                ->limit(1)
        );
    }
}
