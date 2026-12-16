<?php

namespace App\Models;

use App\Models\Concerns\ProtectedWhenInUse;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class City extends Model
{
    use HasFactory, ProtectedWhenInUse;

    public function isInUse(): bool
    {
        return Listing::where('city_id', $this->id)->exists();
    }

    protected $fillable = ['city', 'county_id', 'latitude', 'longitude'];

    public function county() {
        return $this->belongsTo('App\Models\County');
    }
}
