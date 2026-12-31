<?php

namespace App\Actions\Admin;

use App\Enums\BookingStatus;
use App\Events\SlotBooked;
use App\Events\SlotHeld;
use App\Events\SlotReleased;
use App\Models\Booking;
use App\Models\StaffProfile;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AdminRescheduleBookingAction
{
    public function __construct(
        private readonly AvailabilityService $availabilityService,
    ) {}

    public function execute(
        int $bookingId,
        int $newStaffProfileId,
        CarbonImmutable|string $newStartAtUtc,
        ?string $reason = null,
        ?int $actorUserId = null,
    ): Booking {
        $lookup = Booking::query()->findOrFail($bookingId, ['id', 'business_id', 'staff_profile_id']);

        $staffIds = array_values(array_unique([$lookup->staff_profile_id, $newStaffProfileId]));
        sort($staffIds);

        return DB::transaction(function () use ($lookup, $staffIds, $newStaffProfileId, $newStartAtUtc, $reason, $actorUserId): Booking {
            // Canonical lock order: staff_profiles (ascending ID) -> bookings.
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

            if (! in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::PendingPayment], true)) {
                throw new RuntimeException("Không thể đổi lịch cho đơn ở trạng thái {$booking->status->value}.");
            }

            if (! $targetStaff->services()->whereKey($booking->service_id)->exists()) {
                throw new RuntimeException('Chuyên viên này hiện không đảm nhận dịch vụ của đơn đặt.');
            }

            $service = $booking->service;
            $timezone = $booking->business?->timezone ?: 'Asia/Ho_Chi_Minh';
            $targetStartUtc = CarbonImmutable::parse($newStartAtUtc, 'UTC')->utc();

            $durationMinutes = (int) ($booking->service_duration_snapshot ?: $service->duration_minutes);
            $bufferBefore = (int) ($booking->service_buffer_before_snapshot ?? $service->buffer_before_minutes);
            $bufferAfter = (int) ($booking->service_buffer_after_snapshot ?? $service->buffer_after_minutes);

            $scheduleError = $this->availabilityService->validateSlotAllowed($targetStaff, $service, $targetStartUtc, $timezone);
            if ($scheduleError !== null) {
                throw new RuntimeException($scheduleError);
            }

            $maxPerSlot = max(1, (int) ($booking->business?->max_bookings_per_staff_slot ?: 1));
            $nowUtc = CarbonImmutable::now('UTC');
            $checkStartUtc = $targetStartUtc->subMinutes($bufferBefore);
            $newEndUtc = $targetStartUtc->addMinutes($durationMinutes + $bufferAfter);

            $overlapCount = Booking::query()
                ->where('staff_profile_id', $targetStaff->id)
                ->whereKeyNot($booking->id)
                ->where(function ($query) use ($nowUtc): void {
                    $query->where('status', BookingStatus::Confirmed->value)
                        ->orWhere(function ($pending) use ($nowUtc): void {
                            $pending->where('status', BookingStatus::PendingPayment->value)
                                ->where('hold_expires_at', '>', $nowUtc);
                        });
                })
                ->where('start_at_utc', '<', $newEndUtc)
                ->where('end_at_utc', '>', $checkStartUtc)
                ->count();

            if ($overlapCount >= $maxPerSlot) {
                throw new RuntimeException('Khung giờ mới đã có người giữ chỗ hoặc đã kín.');
            }

            $oldStartUtc = $booking->start_at_utc;
            $oldEndUtc = $booking->end_at_utc;
            $oldStaffId = $booking->staff_profile_id;

            $booking->update([
                'staff_profile_id' => $targetStaff->id,
                'start_at_utc' => $targetStartUtc,
                'end_at_utc' => $newEndUtc,
            ]);

            $oldLocal = CarbonImmutable::instance($oldStartUtc)->setTimezone($timezone)->format('H:i d/m/Y');
            $newLocal = $targetStartUtc->setTimezone($timezone)->format('H:i d/m/Y');
            $logReason = trim(($reason ? "{$reason} · " : '') . "Admin đổi lịch: {$oldLocal} (#{$oldStaffId}) → {$newLocal} (#{$targetStaff->id})");

            $booking->statusLogs()->create([
                'from_status' => $booking->status->value,
                'to_status' => $booking->status->value,
                'reason' => $logReason,
                'changed_by' => $actorUserId,
            ]);

            $isConfirmed = $booking->status === BookingStatus::Confirmed;
            DB::afterCommit(static function () use ($oldStaffId, $oldStartUtc, $oldEndUtc, $targetStaff, $targetStartUtc, $newEndUtc, $timezone, $isConfirmed): void {
                SlotReleased::dispatch($oldStaffId, $oldStartUtc, $oldEndUtc, $timezone);
                if ($isConfirmed) {
                    SlotBooked::dispatch($targetStaff->id, $targetStartUtc, $newEndUtc, $timezone);
                } else {
                    SlotHeld::dispatch($targetStaff->id, $targetStartUtc, $newEndUtc, $timezone);
                }
            });

            return $booking->fresh();
        });
    }
}
