<?php

namespace App\Models;

use App\Models\Concerns\ProtectedWhenInUse;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class County extends Model
{
    use HasFactory, ProtectedWhenInUse;

    public function isInUse(): bool
    {
        return Listing::whereHas('city', fn ($q) => $q->where('county_id', $this->id))->exists();
    }

    protected $fillable = ['county', 'country'];

    public function city() {
        return $this->hasMany('App\Models\City', 'county_id');
    }
}
