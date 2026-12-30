<?php

namespace App\Models;

use App\Enums\MembershipTier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PromoCampaign extends Model
{
    protected $fillable = [
        'business_id',
        'title',
        'subject',
        'body',
        'voucher_id',
        'inactive_days',
        'min_tier',
        'status',
        'total_recipients',
        'queued_at_utc',
        'sent_at_utc',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'inactive_days' => 'integer',
            'min_tier' => MembershipTier::class,
            'total_recipients' => 'integer',
            'queued_at_utc' => 'datetime',
            'sent_at_utc' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(PromoCampaignLog::class, 'campaign_id');
    }
}
