<?php

namespace App\Models;

use App\Models\Concerns\HidesBlockedSellers;
use App\Models\Concerns\Promotable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SparePart extends Model
{
    use HasFactory, HidesBlockedSellers, Promotable;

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
