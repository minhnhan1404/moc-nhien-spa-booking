<?php

namespace App\Models;

use App\Enums\VoucherRedemptionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VoucherRedemption extends Model
{
    protected $fillable = [
        'business_id',
        'voucher_id',
        'booking_id',
        'user_id',
        'customer_phone_normalized',
        'discount_amount',
        'status',
        'redeemed_at_utc',
        'released_at_utc',
    ];

    protected function casts(): array
    {
        return [
            'discount_amount' => 'integer',
            'status' => VoucherRedemptionStatus::class,
            'redeemed_at_utc' => 'datetime',
            'released_at_utc' => 'datetime',
        ];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
