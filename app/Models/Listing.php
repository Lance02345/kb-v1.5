<?php

namespace App\Models;

use App\Models\Concerns\HidesBlockedSellers;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Listing extends Model
{
    use HasFactory, HidesBlockedSellers;

    public const LIVE_STATUSES = ['Approved', 'Active'];

    protected $fillable = [
        'ads_status', 
        'ads_featured', 
        'ads_duration', 
        'category_id',
        'city_id',
        'package_id',
        'vehicle_id',
        'user_id'
    ];

    protected $casts = ['promoted_until' => 'date'];

    /** The last day of a paid promotion that is running now, or null. */
    public function promotedUntil(): ?Carbon
    {
        $running = $this->promoted_until?->gte(Carbon::today()) && in_array($this->ads_status, self::LIVE_STATUSES, true);

        return $running ? $this->promoted_until : null;
    }

    public function isFeatured(): bool
    {
        return $this->promotedUntil() !== null || in_array($this->ads_featured, ['1', 'yes', 'Featured'], true);
    }

    /** Badge for public cards. */
    public function badge(): string
    {
        return $this->promotedUntil() ? 'Promoted' : ($this->isFeatured() ? 'Featured' : 'Live');
    }

    public function isExpired(): bool
    {
        return strtolower((string) $this->ads_status) === 'expired';
    }

    /**
     * ads_duration is a text column holding the end date. Returns null when it isn't a real date
     * (older admin edits saved a number of days, e.g. "30").
     */
    public function endDate(): ?Carbon
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $this->ads_duration, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return Carbon::create((int) $m[1], (int) $m[2], (int) $m[3])->startOfDay();
    }

    public function category() {
        return $this->belongsTo(Category::class, 'category_id');
    }
    public function sparePart () {
        return $this->belongsTo(SparePart::class);
    }
    public function city () {
        return $this->belongsTo(City::class, 'city_id');
    }
    public function package () {
        return $this->belongsTo(Package::class, 'package_id');
    }
    public function user () {
        return $this->belongsTo(User::class, 'user_id');
    }
    
        public function invoice (){
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }
    
       public function vehicles()
    {
        return $this->hasMany(Vehicle::class);
    }
    


    
    
  
}
