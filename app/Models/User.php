<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\ProtectedWhenInUse;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;


class User extends Authenticatable
{
    use HasFactory, Notifiable, ProtectedWhenInUse;

    public const BLOCKED_MESSAGE = 'Your account has been blocked. Contact us if you think this is a mistake.';

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    /** Admins can still open a blocked seller's pages. */
    public function isHiddenFrom(?User $viewer): bool
    {
        return $this->isBlocked() && !($viewer?->is_superadmin || $viewer?->is_admin);
    }

    /** The first page after signing in. Sellers may not open the admin dashboard. */
    public function homeUrl(): string
    {
        return route($this->is_superadmin || $this->is_admin ? 'admin.dashboard' : 'user.my_list');
    }

    public function isInUse(): bool
    {
        return Listing::where('user_id', $this->id)->exists()
            || Invoice::where('user_id', $this->id)->exists()
            || SparePart::where('user_id', $this->id)->exists()
            || Garage::where('user_id', $this->id)->exists()
            || Carevent::where('user_id', $this->id)->exists();
    }


    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone_number',
        'isVerified',
        'avatar',
        'social_links',
        'identification_number',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];



    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'phone_verified_at' => 'datetime',
        'blocked_at' => 'datetime',
    ];
    public function listing () {
        return $this->hasMany( 'App\Models\Listing');
    }
    
    
    public function sparePart () {
        return $this->belongsTo(SparePart::class);
    }

    public function savedSearches()
    {
        return $this->hasMany(SavedSearch::class);
    }



   // Define the relationship with favorite vehicles
    public function favorites()
    {
        return $this->hasMany(Favourites::class);
    }
    
    public function invoice(){

        return $this->hasMany(Invoice::class, 'invoice_id');
    }



    // 

    public function roles(){
        return $this->belongsToMany(Role::class);
    }
    public function getIsSuperAdminAttribute()
    {
        return $this->roles()->where('id', 1)->exists();
       

    }
    
    public function getIsManagerAttribute()
    {
        return $this->roles()->where('id', 5)->exists();
    }
    public function getIsAdminAttribute()
    {
        return $this->roles()->where('id', 2)->exists();
    }
    public function getIsUserAttribute()
   {
       $userIdsToCheck = [1, 2];
            return !$this->roles()->whereIn('id', $userIdsToCheck)->exists();
   }
    public function getIsBusinessAttribute()
    {
        return $this->roles()->where('id', 4)->exists();
    }
    public function setPasswordAttribute($input)
{
    if ($input) {
        $hashedPassword = Hash::make($input);
        $this->attributes['password'] = $hashedPassword;
    }
}
    

}
