<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Package extends Model
{
    use HasFactory;
    protected $fillable = [
    'package_name',
     'package_amount', 
     'package_duration',
     'package_featured',
     'description',
    ];

    protected $casts = ['is_active' => 'boolean'];
    protected $attributes = ['is_active' => true];

    protected static function booted(): void
    {
        // The database deletes every listing and invoice of a deleted package, so never allow it.
        static::deleting(fn (Package $package) => $package->isInUse() ? false : null);
    }

    public function isInUse(): bool
    {
        return Listing::where('package_id', $this->id)->exists() || Invoice::where('package_id', $this->id)->exists();
    }

    /** Paid packages that sellers can buy now, cheapest first. */
    public function scopeForSale(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('package_amount', '>', 0)->orderBy('package_amount');
    }

    public function listing () {
        return $this->hasMany( 'App\Models\Listing');
    }
    
        public function Invoice (){
        return $this->hasMany(Invoice::class, 'invoice_id');
    }
}
