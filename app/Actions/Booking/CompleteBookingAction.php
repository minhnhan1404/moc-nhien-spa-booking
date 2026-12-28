<?php

namespace App\Actions\Booking;

use App\Actions\Loyalty\AwardLoyaltyPointsAction;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\StaffProfile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CompleteBookingAction
{
    public function __construct(
        private readonly AwardLoyaltyPointsAction $awardLoyaltyPointsAction,
    ) {}

    /**
     * @return array{booking: Booking, points_awarded: int}
     */
    public function execute(string $bookingCode, ?int $changedBy = null): array
    {
        // Read staff_profile_id outside transaction to keep canonical lock order:
        // staff_profiles -> bookings -> users.
        $lookup = Booking::query()
            ->where('booking_code', $bookingCode)
            ->firstOrFail(['id', 'staff_profile_id']);

        return DB::transaction(function () use ($lookup, $changedBy): array {
            StaffProfile::query()
                ->whereKey($lookup->staff_profile_id)
                ->lockForUpdate()
                ->firstOrFail();

            $booking = Booking::query()
                ->whereKey($lookup->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($booking->status !== BookingStatus::Confirmed) {
                throw new RuntimeException('Chỉ có thể hoàn thành lịch hẹn đang ở trạng thái đã xác nhận.');
            }

            $booking->update([
                'status' => BookingStatus::Completed,
            ]);

            $booking->statusLogs()->create([
                'from_status' => BookingStatus::Confirmed->value,
                'to_status' => BookingStatus::Completed->value,
                'reason' => 'Quản trị viên xác nhận hoàn thành dịch vụ',
                'changed_by' => $changedBy,
            ]);

            $pointLog = $this->awardLoyaltyPointsAction->execute($booking->id);

            return [
                'booking' => $booking->fresh(),
                'points_awarded' => $pointLog?->points_delta ?? 0,
            ];
        });
    }
}
