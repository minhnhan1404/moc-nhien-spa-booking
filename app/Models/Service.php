<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Service extends Model
{
    protected $fillable = [
        'business_id',
        'name',
        'description',
        'duration_minutes',
        'buffer_before_minutes',
        'buffer_after_minutes',
        'price',
        'deposit_type',
        'deposit_value',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'buffer_before_minutes' => 'integer',
            'buffer_after_minutes' => 'integer',
            'price' => 'integer',
            'deposit_value' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function computeDepositAmount(): int
    {
        $deposit = $this->deposit_type === 'percent'
            ? (int) round(($this->price * $this->deposit_value) / 100)
            : $this->deposit_value;

        return max(0, min($this->price, $deposit));
    }
}
