<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CancellationPolicy extends Model
{
    protected $fillable = [
        'business_id',
        'name',
        'full_refund_hours_before',
        'full_refund_percent',
        'partial_refund_hours_before',
        'partial_refund_percent',
        'late_cancel_refund_percent',
        'max_reschedules',
        'reschedule_hours_before',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'full_refund_hours_before' => 'integer',
            'full_refund_percent' => 'integer',
            'partial_refund_hours_before' => 'integer',
            'partial_refund_percent' => 'integer',
            'late_cancel_refund_percent' => 'integer',
            'max_reschedules' => 'integer',
            'reschedule_hours_before' => 'integer',
            'is_default' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
