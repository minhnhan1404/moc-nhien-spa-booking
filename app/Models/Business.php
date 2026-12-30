<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Business extends Model
{
    protected $fillable = [
        'name',
        'tagline',
        'address',
        'phone',
        'timezone',
        'policy_text',
        'booking_advance_days',
        'slot_interval_minutes',
        'hold_minutes',
        'max_bookings_per_staff_slot',
        'allow_staff_selection',
        'guide_before_booking',
        'guide_after_booking',
    ];

    protected function casts(): array
    {
        return [
            'booking_advance_days' => 'integer',
            'slot_interval_minutes' => 'integer',
            'hold_minutes' => 'integer',
            'max_bookings_per_staff_slot' => 'integer',
            'allow_staff_selection' => 'boolean',
        ];
    }

    public function staffProfiles(): HasMany
    {
        return $this->hasMany(StaffProfile::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function serviceCategories(): HasMany
    {
        return $this->hasMany(ServiceCategory::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function cancellationPolicies(): HasMany
    {
        return $this->hasMany(CancellationPolicy::class);
    }

    public function hours(): HasMany
    {
        return $this->hasMany(BusinessHour::class);
    }

    public function timeOffs(): HasMany
    {
        return $this->hasMany(TimeOff::class);
    }
}
