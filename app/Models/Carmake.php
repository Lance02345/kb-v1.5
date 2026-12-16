<?php

namespace App\Models;

use App\Models\Concerns\ProtectedWhenInUse;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Carmake extends Model
{
    use HasFactory, ProtectedWhenInUse;

    public function isInUse(): bool
    {
        return Vehicle::whereHas('carmodel', fn ($q) => $q->where('make_id', $this->id))->exists();
    }

    protected $fillable = [
        'make',
        ];
        public function carmodel () {
            return $this->hasMany( 'App\Models\Carmodel');
        }
}
