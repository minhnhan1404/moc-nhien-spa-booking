<?php

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\StaffProfile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MarkNoShowAction
{
    public function execute(string $bookingCode, ?int $changedBy = null): Booking
    {
        // Canonical lock order: staff_profiles -> bookings.
        $lookup = Booking::query()
            ->where('booking_code', $bookingCode)
            ->firstOrFail(['id', 'staff_profile_id']);

        return DB::transaction(function () use ($lookup, $changedBy): Booking {
            StaffProfile::query()
                ->whereKey($lookup->staff_profile_id)
                ->lockForUpdate()
                ->firstOrFail();

            $booking = Booking::query()
                ->whereKey($lookup->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($booking->status !== BookingStatus::Confirmed) {
                throw new RuntimeException('Chỉ có thể đánh dấu không đến cho lịch hẹn đã xác nhận.');
            }

            $booking->update([
                'status' => BookingStatus::NoShow,
            ]);

            $booking->statusLogs()->create([
                'from_status' => BookingStatus::Confirmed->value,
                'to_status' => BookingStatus::NoShow->value,
                'reason' => 'Khách không đến theo lịch hẹn (no_show)',
                'changed_by' => $changedBy,
            ]);

            // Intentionally do NOT award points, refund deposit, or release voucher redemptions.
            return $booking->fresh();
        });
    }
}
