<?php

namespace App\Models;

use App\Enums\MembershipTier;
use App\Enums\VoucherDiscountType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Voucher extends Model
{
    protected $fillable = [
        'business_id',
        'code',
        'name',
        'description',
        'discount_type',
        'discount_value',
        'max_discount_amount',
        'min_order_amount',
        'usage_limit',
        'per_user_limit',
        'min_tier',
        'starts_at_utc',
        'expires_at_utc',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'discount_type' => VoucherDiscountType::class,
            'discount_value' => 'integer',
            'max_discount_amount' => 'integer',
            'min_order_amount' => 'integer',
            'usage_limit' => 'integer',
            'per_user_limit' => 'integer',
            'min_tier' => MembershipTier::class,
            'starts_at_utc' => 'datetime',
            'expires_at_utc' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(VoucherRedemption::class);
    }
}
