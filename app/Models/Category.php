<?php

namespace App\Models;

use App\Models\Concerns\ProtectedWhenInUse;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasFactory, ProtectedWhenInUse;

    /** The code relies on these numbers: 2 is cars for sale, 7 is events. */
    private const REQUIRED_IDS = [2, 7];

    public function isInUse(): bool
    {
        return in_array((int) $this->id, self::REQUIRED_IDS, true) || Listing::where('category_id', $this->id)->exists();
    }

    protected $fillable = ['category_name', 'slug'];

    public function getRouteKeyName()
    {
        return 'slug';
    }
 
}
