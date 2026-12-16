<?php

namespace App\Models;

use App\Models\Concerns\HidesBlockedSellers;
use App\Models\Concerns\Promotable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class Vehicle extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'title',
        'ad_type',
        'year_of_build',
        'is_carhire',
        'condition',
        'mileage',
        'transmission',
        'fuel_type',
        'exchange',
        'price',
        'description',
        'body_type',
        'duty_type',
        'interior_type',
        'engine_size',
        'address',
        'vehicle_type',
        'front_img',
        'back_img',
        'right_img',
        'left_img',
        'interiorf_img',
        'interiorb_img',
        'engine_img',
        'opt_img1',
        'opt_img2',
        'opt_img3',
        'instagram_link',
        'facebook_link',
        'youtube_link',
        'color',
        'views',
        

        
    ];

    private const PHOTO_FIELDS = [
        'front_img', 'back_img', 'right_img', 'left_img', 'interiorf_img',
        'interiorb_img', 'engine_img', 'opt_img1', 'opt_img2', 'opt_img3',
    ];

    public function label(): string
    {
        return trim(implode(' ', array_filter([
            $this->carmodel?->carmake?->make,
            $this->carmodel?->model,
            $this->year_of_build,
        ]))) ?: 'Vehicle';
    }

    public function photoCount(): int
    {
        return count(array_filter($this->only(self::PHOTO_FIELDS)));
    }

 public function listing()
    {
        return $this->belongsTo(Listing::class);
    }
    

    public function vehiclephotos(){
        return $this->hasMany(Vehicle_photo::class, 'vehicle_id');
    }
    public function carmodel(){
        return $this->belongsTo(Carmodel::class, 'model_id');
    }

    public function scopeFilterByRequest($query, Request $request)
    {
        if ($request->input('model_id')) {
            $query->where('model_id', '=', $request->input('model_id'));
        }

       

        return $query;
    }

    Public function favorites(){
                return $this->belongsToMany(Favourites::class);
    }
 



    use HasFactory, HidesBlockedSellers, Promotable;
}
