<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class SparePart extends Model
{
    use HasFactory;

        public const CATEGORIES = [
            'Engine Parts',
            'Transmission',
            'Suspension & Steering',
            'Brakes',
            'Electrical & Lighting',
            'Body & Exterior',
            'Interior',
            'Tyres & Wheels',
            'Filters & Fluids',
            'Accessories',
            'Other',
        ];
    
        protected $fillable = [
            'category',
            'make', 
            'item_name',
            'item_description',
            'condition',
            'location',
            'location_normalized',
            'latitude',
            'longitude',
            'price',
            'user_id',
            'listing_id',
            'invoice_id',
            'front_img',
            'back_img',
            'right_img',
            'left_img',
            'interiorf_img',
            'interiorb_img',
            'opt_img1',
            'opt_img2',
            'opt_img3',
        ];

        /** The last day of a paid promotion that is running now, or null. */
        public function promotedUntil(): ?Carbon
        {
            $listing = $this->listing;

            if (!$listing || (int) $listing->package?->package_amount <= 0 || !in_array($listing->ads_status, Listing::LIVE_STATUSES, true)) {
                return null;
            }

            $end = $listing->endDate();

            return $end && $end->gte(Carbon::today()) ? $end : null;
        }

        /** Promoted parts first, dearest package at the top. Must match promotedUntil(). */
        public function scopePromotedFirst(Builder $query): Builder
        {
            return $query->with('listing.package')->orderByDesc(
                Listing::query()
                    ->join('packages', 'packages.id', '=', 'listings.package_id')
                    ->whereColumn('listings.id', 'spare_parts.listing_id')
                    ->where('packages.package_amount', '>', 0)
                    ->whereIn('listings.ads_status', Listing::LIVE_STATUSES)
                    ->where('listings.ads_duration', 'like', '____-__-__%')
                    ->where('listings.ads_duration', '>=', Carbon::today()->format('Y-m-d'))
                    ->select('packages.package_amount')
                    ->limit(1)
            );
        }

        public function user () {
            return $this->belongsTo(User::class, 'user_id');
        }

        public function listing () {
            return $this->belongsTo(Listing::class, 'listing_id');
        }

        public function category() {
            return $this->belongsTo(Category::class, 'category_id');
        }
        public function city () {
            return $this->belongsTo(City::class, 'city_id');
        }
        public function package () {
            return $this->belongsTo(Package::class);
        }

        public function invoice (){
            return $this->belongsTo(Invoice::class, 'invoice_id');
        }
        
           public function vehicles()
        {
            return $this->hasMany(Vehicle::class);
        }
   
    
}
