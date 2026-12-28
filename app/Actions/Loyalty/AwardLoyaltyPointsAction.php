<?php

namespace App\Actions\Loyalty;

use App\Enums\BookingStatus;
use App\Enums\MembershipTier;
use App\Models\Booking;
use App\Models\LoyaltyPointLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AwardLoyaltyPointsAction
{
    public const EVENT_BOOKING_COMPLETED = 'booking_completed';

    public function execute(int $bookingId): ?LoyaltyPointLog
    {
        $lookup = Booking::query()->find($bookingId, ['id', 'user_id', 'status']);
        if ($lookup === null || $lookup->user_id === null || $lookup->status !== BookingStatus::Completed) {
            return null;
        }

        return DB::transaction(function () use ($lookup): ?LoyaltyPointLog {
            // Canonical lock order: bookings -> users.
            $booking = Booking::query()
                ->whereKey($lookup->id)
                ->lockForUpdate()
                ->first();

            if ($booking === null || $booking->user_id === null || $booking->status !== BookingStatus::Completed) {
                return null;
            }

            $user = User::query()
                ->whereKey($booking->user_id)
                ->lockForUpdate()
                ->first();

            if ($user === null) {
                return null;
            }

            $existing = LoyaltyPointLog::query()
                ->where('booking_id', $booking->id)
                ->where('event_type', self::EVENT_BOOKING_COMPLETED)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $pointsDelta = intdiv(max(0, $booking->total_amount), 10000);
            if ($pointsDelta <= 0) {
                return null;
            }

            $newBalance = max(0, (int) $user->loyalty_points + $pointsDelta);
            $currentTier = $user->membership_tier ?? MembershipTier::Member;
            $resolvedTier = MembershipTier::resolveForPoints($newBalance);
            // Only auto-upgrade tier; never downgrade automatically.
            $nextTier = $resolvedTier->rank() > $currentTier->rank() ? $resolvedTier : $currentTier;

            $user->loyalty_points = $newBalance;
            $user->membership_tier = $nextTier;
            $user->save();

            return LoyaltyPointLog::query()->create([
                'business_id' => $booking->business_id,
                'user_id' => $user->id,
                'booking_id' => $booking->id,
                'event_type' => self::EVENT_BOOKING_COMPLETED,
                'points_delta' => $pointsDelta,
                'balance_after' => $newBalance,
                'note' => "Tích điểm hoàn tất đơn {$booking->booking_code}",
                'created_at_utc' => CarbonImmutable::now('UTC'),
            ]);
        });
    }
}
