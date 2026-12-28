<?php

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Events\SlotReleased;
use App\Models\Booking;
use App\Models\StaffProfile;
use App\Models\Voucher;
use App\Services\VoucherService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ExpireStaleBookingsAction
{
    public function execute(?CarbonImmutable $nowUtc = null): int
    {
        $now = ($nowUtc ?? CarbonImmutable::now('UTC'))->utc();

        $candidates = Booking::query()
            ->where('status', BookingStatus::PendingPayment->value)
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<=', $now)
            ->get(['id', 'staff_profile_id', 'voucher_id']);

        $expiredCount = 0;

        foreach ($candidates as $candidate) {
            $didExpire = DB::transaction(function () use ($candidate, $now): bool {
                // Canonical lock order: staff_profiles -> vouchers -> bookings.
                StaffProfile::query()
                    ->whereKey($candidate->staff_profile_id)
                    ->lockForUpdate()
                    ->first();

                if ($candidate->voucher_id !== null) {
                    Voucher::query()->whereKey($candidate->voucher_id)->lockForUpdate()->first();
                }

                $booking = Booking::query()
                    ->with('business')
                    ->whereKey($candidate->id)
                    ->lockForUpdate()
                    ->first();

                if (
                    $booking === null
                    || $booking->status !== BookingStatus::PendingPayment
                    || $booking->hold_expires_at === null
                    || $booking->hold_expires_at->greaterThan($now)
                ) {
                    return false;
                }

                $booking->update([
                    'status' => BookingStatus::Expired,
                ]);

                if ($booking->voucher_id !== null) {
                    app(VoucherService::class)->releaseForBooking($booking, $now);
                }

                $booking->statusLogs()->create([
                    'from_status' => BookingStatus::PendingPayment->value,
                    'to_status' => BookingStatus::Expired->value,
                    'reason' => 'Hết hạn giữ chỗ tự động (bookings:expire-stale)',
                    'changed_by' => null,
                ]);

                $timezone = $booking->business?->timezone ?: 'Asia/Ho_Chi_Minh';
                DB::afterCommit(static function () use ($booking, $timezone): void {
                    SlotReleased::dispatch(
                        $booking->staff_profile_id,
                        $booking->start_at_utc,
                        $booking->end_at_utc,
                        $timezone
                    );
                });

                return true;
            });

            if ($didExpire) {
                $expiredCount++;
            }
        }

        return $expiredCount;
    }
}
