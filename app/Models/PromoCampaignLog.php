<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;

class PromoCampaignLog extends Model
{
    protected $fillable = [
        'campaign_id',
        'user_id',
        'status',
        'sent_at_utc',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'sent_at_utc' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(PromoCampaign::class, 'campaign_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Atomically claim a campaign recipient row so parallel/retried workers cannot double-send.
     */
    public static function claim(int $campaignId, int $userId): ?self
    {
        try {
            return self::query()->create([
                'campaign_id' => $campaignId,
                'user_id' => $userId,
                'status' => 'pending',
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
