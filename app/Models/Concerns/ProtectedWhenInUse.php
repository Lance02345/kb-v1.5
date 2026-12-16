<?php

namespace App\Models\Concerns;

/**
 * The database deletes everything that points at a deleted row (listings, cars, invoices).
 * This refuses the delete while there is anything to lose.
 */
trait ProtectedWhenInUse
{
    abstract public function isInUse(): bool;

    protected static function bootProtectedWhenInUse(): void
    {
        static::deleting(fn (self $model) => $model->isInUse() ? false : null);
    }
}
