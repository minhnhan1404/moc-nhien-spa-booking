<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminNotification extends Model
{
    protected $fillable = [
        'business_id',
        'type',
        'title',
        'body',
        'booking_id',
        'target_url',
        'dedupe_key',
        'read_at_utc',
        'read_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'read_at_utc' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function readBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'read_by_user_id');
    }

    public static function sanitizeTargetUrl(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }
        $trimmed = trim($url);
        if ($trimmed === '' || ! str_starts_with($trimmed, '/admin/')) {
            return null;
        }
        if (str_starts_with($trimmed, '//')) {
            return null;
        }

        return $trimmed;
    }
}
