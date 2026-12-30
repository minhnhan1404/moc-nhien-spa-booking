<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;

class NotificationLog extends Model
{
    protected $fillable = [
        'booking_id',
        'type',
        'channel',
        'recipient',
        'sent_at_utc',
    ];

    protected function casts(): array
    {
        return [
            'sent_at_utc' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * Atomically claim a notification slot so parallel/retried workers cannot double-send.
     */
    public static function claim(int $bookingId, string $type, string $recipient): ?self
    {
        try {
            return self::query()->create([
                'booking_id' => $bookingId,
                'type' => $type,
                'channel' => 'mail',
                'recipient' => $recipient,
                'sent_at_utc' => CarbonImmutable::now('UTC'),
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        } catch (QueryException $e) {
            $errorInfo = $e->errorInfo ?? [];
            if (($errorInfo[0] ?? null) === '23000' && in_array($errorInfo[1] ?? null, [1062, 19], true)) {
                return null;
            }

            throw $e;
        }
    }
}
