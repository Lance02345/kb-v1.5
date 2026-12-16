<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    public const SUPERADMIN = 1;

    protected $fillable = [
        'title'
    ];
    use HasFactory;

    public function permissions(){
        return $this->belongsToMany(Permission::class);
    }

}
