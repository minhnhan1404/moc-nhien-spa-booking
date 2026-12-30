<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Service extends Model
{
    protected $fillable = [
        'business_id',
        'category_id',
        'code',
        'name',
        'short_description',
        'description',
        'image_path',
        'status',
        'sort_order',
        'duration_minutes',
        'buffer_before_minutes',
        'buffer_after_minutes',
        'price',
        'surcharge_amount',
        'deposit_type',
        'deposit_value',
        'terms_note',
        'cancellation_note',
        'allow_staff_selection',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'duration_minutes' => 'integer',
            'buffer_before_minutes' => 'integer',
            'buffer_after_minutes' => 'integer',
            'price' => 'integer',
            'surcharge_amount' => 'integer',
            'deposit_value' => 'integer',
            'allow_staff_selection' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'category_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function staffProfiles(): BelongsToMany
    {
        return $this->belongsToMany(StaffProfile::class, 'staff_service');
    }

    public function totalUnitPrice(): int
    {
        return (int) $this->price + (int) ($this->surcharge_amount ?? 0);
    }

    public function computeDepositAmount(): int
    {
        $baseTotal = $this->totalUnitPrice();
        $deposit = $this->deposit_type === 'percent'
            ? (int) round(($baseTotal * $this->deposit_value) / 100)
            : $this->deposit_value;

        return max(0, min($baseTotal, $deposit));
    }

    public function imageUrl(): ?string
    {
        if (empty($this->image_path)) {
            return null;
        }
        if (str_starts_with($this->image_path, 'https://')) {
            return $this->image_path;
        }

        return Storage::disk('public')->url($this->image_path);
    }
}
