<?php

namespace App\Models;

use App\Models\Concerns\ProtectedWhenInUse;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Carmodel extends Model
{
    use HasFactory, ProtectedWhenInUse;

    public function isInUse(): bool
    {
        return Vehicle::where('model_id', $this->id)->exists();
    }

    protected $fillable = [
        'model',
        'model_year',
        'make_id',
        ];

    public function carmake () {
        return $this->belongsTo('App\Models\Carmake', 'make_id');
    }
  
}
