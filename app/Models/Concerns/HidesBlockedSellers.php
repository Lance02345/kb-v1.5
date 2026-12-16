<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Every public query must use this. Listing statuses are left alone when a user is blocked,
 * so unblocking puts everything back as it was.
 */
trait HidesBlockedSellers
{
    public function scopeFromActiveSellers(Builder $query): Builder
    {
        $seller = method_exists($this, 'user') ? 'user' : 'listing.user';

        return $query->whereDoesntHave($seller, fn (Builder $user) => $user->whereNotNull('blocked_at'));
    }
}
