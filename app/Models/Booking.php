<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    protected $fillable = [
        'business_id',
        'service_id',
        'service_name_snapshot',
        'service_duration_snapshot',
        'service_buffer_before_snapshot',
        'service_buffer_after_snapshot',
        'service_unit_price_snapshot',
        'service_deposit_snapshot',
        'staff_profile_id',
        'user_id',
        'customer_id',
        'booking_code',
        'customer_name',
        'customer_phone',
        'customer_email',
        'start_at_utc',
        'end_at_utc',
        'status',
        'hold_expires_at',
        'subtotal_amount',
        'discount_amount',
        'voucher_id',
        'voucher_code',
        'total_amount',
        'deposit_amount',
        'internal_note',
        'rescheduled_from_id',
    ];

    protected function casts(): array
    {
        return [
            'start_at_utc' => 'datetime',
            'end_at_utc' => 'datetime',
            'hold_expires_at' => 'datetime',
            'status' => BookingStatus::class,
            'service_duration_snapshot' => 'integer',
            'service_buffer_before_snapshot' => 'integer',
            'service_buffer_after_snapshot' => 'integer',
            'service_unit_price_snapshot' => 'integer',
            'service_deposit_snapshot' => 'integer',
            'subtotal_amount' => 'integer',
            'discount_amount' => 'integer',
            'total_amount' => 'integer',
            'deposit_amount' => 'integer',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function staffProfile(): BelongsTo
    {
        return $this->belongsTo(StaffProfile::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(BookingStatusLog::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(NotificationLog::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function voucherRedemption(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(VoucherRedemption::class);
    }
}
