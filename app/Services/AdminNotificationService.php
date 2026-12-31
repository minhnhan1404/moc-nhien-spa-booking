<?php

namespace App\Services;

use App\Models\AdminNotification;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Throwable;

class AdminNotificationService
{
    public function record(
        int $businessId,
        string $type,
        string $title,
        string $body,
        ?int $bookingId = null,
        ?string $targetUrl = null,
        ?string $dedupeKey = null,
    ): ?AdminNotification {
        $safeUrl = AdminNotification::sanitizeTargetUrl($targetUrl);

        try {
            if ($dedupeKey !== null) {
                $existing = AdminNotification::query()->where('dedupe_key', $dedupeKey)->first();
                if ($existing !== null) {
                    return $existing;
                }
            }

            return AdminNotification::query()->create([
                'business_id' => $businessId,
                'type' => $type,
                'title' => mb_substr($title, 0, 150),
                'body' => mb_substr($body, 0, 500),
                'booking_id' => $bookingId,
                'target_url' => $safeUrl,
                'dedupe_key' => $dedupeKey,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $dedupeKey ? AdminNotification::query()->where('dedupe_key', $dedupeKey)->first() : null;
        } catch (QueryException $e) {
            $errorInfo = $e->errorInfo ?? [];
            if (($errorInfo[0] ?? null) === '23000' && in_array($errorInfo[1] ?? null, [1062, 19], true)) {
                return $dedupeKey ? AdminNotification::query()->where('dedupe_key', $dedupeKey)->first() : null;
            }
            Log::warning('Failed to record admin notification', ['type' => $type, 'error' => $e->getMessage()]);

            return null;
        } catch (Throwable $e) {
            Log::warning('Failed to record admin notification', ['type' => $type, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
