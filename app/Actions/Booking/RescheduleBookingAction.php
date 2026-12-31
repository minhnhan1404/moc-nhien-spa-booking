<?php

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Events\SlotBooked;
use App\Events\SlotReleased;
use App\Models\Booking;
use App\Models\StaffProfile;
use App\Services\AvailabilityService;
use App\Services\CancellationPolicyService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RescheduleBookingAction
{
    public function __construct(
        private readonly CancellationPolicyService $policyService,
        private readonly AvailabilityService $availabilityService,
    ) {}

    public function execute(
        string $bookingCode,
        int $newStaffProfileId,
        CarbonImmutable|string $newStartAtUtc,
        ?string $reason = null,
        ?int $changedBy = null,
    ): Booking {
        $lookup = Booking::query()
            ->where('booking_code', $bookingCode)
            ->firstOrFail(['id', 'staff_profile_id', 'business_id']);

        $staffIds = array_values(array_unique([$lookup->staff_profile_id, $newStaffProfileId]));
        sort($staffIds);

        return DB::transaction(function () use ($lookup, $staffIds, $newStaffProfileId, $newStartAtUtc, $reason, $changedBy): Booking {
            // Lock staff rows in ascending ID order to prevent AB-BA deadlocks when swapping staff.
            $lockedStaff = StaffProfile::query()
                ->whereIn('id', $staffIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $targetStaff = $lockedStaff->get($newStaffProfileId);
            if ($targetStaff === null || ! $targetStaff->is_active || $targetStaff->business_id !== $lookup->business_id) {
                throw new RuntimeException('Chuyên viên được chọn không hợp lệ hoặc đã ngừng hoạt động.');
            }

            $booking = Booking::query()
                ->with(['service', 'business'])
                ->whereKey($lookup->id)
                ->lockForUpdate()
                ->firstOrFail();

            $nowUtc = CarbonImmutable::now('UTC');
            $eligibility = $this->policyService->evaluateReschedule($booking, $nowUtc);
            if (! $eligibility['allowed']) {
                throw new RuntimeException($eligibility['reason'] ?? 'Không thể đổi lịch cho đơn này.');
            }

            $targetStartUtc = CarbonImmutable::parse($newStartAtUtc, 'UTC')->utc();
            if ($targetStartUtc->lessThanOrEqualTo($nowUtc)) {
                throw new RuntimeException('Thời gian hẹn mới phải nằm trong tương lai.');
            }

            if (
                $targetStaff->id === $booking->staff_profile_id
                && $targetStartUtc->equalTo(CarbonImmutable::instance($booking->start_at_utc)->utc())
            ) {
                throw new RuntimeException('Vui lòng chọn khung giờ hoặc chuyên viên khác lịch hiện tại.');
            }

            $service = $booking->service;
            $hasOverlap = $this->availabilityService->hasOverlap(
                $targetStaff->id,
                $targetStartUtc,
                $service,
                $booking->id,
                $nowUtc
            );

            if ($hasOverlap) {
                throw new RuntimeException('Khung giờ mới vừa có người giữ chỗ hoặc đã kín.');
            }

            $oldStartUtc = $booking->start_at_utc;
            $oldEndUtc = $booking->end_at_utc;
            $oldStartIso = $oldStartUtc->toIso8601String();
            $oldStaffId = $booking->staff_profile_id;
            $newEndUtc = $targetStartUtc->addMinutes($service->duration_minutes + $service->buffer_after_minutes);

            $booking->update([
                'staff_profile_id' => $targetStaff->id,
                'start_at_utc' => $targetStartUtc,
                'end_at_utc' => $newEndUtc,
            ]);

            $note = trim(($reason ? "{$reason} · " : '') . "{$oldStartIso} (staff #{$oldStaffId}) → {$targetStartUtc->toIso8601String()} (staff #{$targetStaff->id})");
            $booking->statusLogs()->create([
                'from_status' => BookingStatus::Confirmed->value,
                'to_status' => BookingStatus::Confirmed->value,
                'reason' => "rescheduled: {$note}",
                'changed_by' => $changedBy,
            ]);

            $timezone = $booking->business?->timezone ?: 'Asia/Ho_Chi_Minh';
            DB::afterCommit(static function () use ($booking, $oldStaffId, $oldStartUtc, $oldEndUtc, $targetStaff, $targetStartUtc, $newEndUtc, $timezone): void {
                SlotReleased::dispatch($oldStaffId, $oldStartUtc, $oldEndUtc, $timezone);
                SlotBooked::dispatch($targetStaff->id, $targetStartUtc, $newEndUtc, $timezone);

                app(\App\Services\AdminNotificationService::class)->record(
                    $booking->business_id,
                    'booking_rescheduled',
                    "Khách đổi lịch · {$booking->booking_code}",
                    "{$booking->customer_name} đã đổi lịch hẹn sang khung giờ mới.",
                    $booking->id,
                    "/admin/bookings?q={$booking->booking_code}",
                    "booking_rescheduled:{$booking->id}:{$targetStartUtc->timestamp}"
                );
            });

            return $booking->fresh();
        });
    }
}
