<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Models\BusinessHour;
use App\Models\Service;
use App\Models\StaffProfile;
use App\Models\StaffSchedule;
use App\Models\TimeOff;
use Carbon\CarbonImmutable;

class AvailabilityService
{
    public const BASE_TIMES = [
        '08:30', '09:30', '10:30', '11:30',
        '13:30', '14:00', '15:00', '16:00', '17:00', '18:30',
    ];

    /**
     * Build the next N calendar dates in the business timezone.
     *
     * @return array<int, array{key: string, dow: string, day: string, label: string}>
     */
    public function upcomingDates(string $timezone, int $days = 7, ?CarbonImmutable $nowUtc = null): array
    {
        $nowLocal = ($nowUtc ?? CarbonImmutable::now('UTC'))->setTimezone($timezone);
        $dowMap = [1 => 'T2', 2 => 'T3', 3 => 'T4', 4 => 'T5', 5 => 'T6', 6 => 'T7', 7 => 'CN'];
        $labelMap = [1 => 'Thứ 2', 2 => 'Thứ 3', 3 => 'Thứ 4', 4 => 'Thứ 5', 5 => 'Thứ 6', 6 => 'Thứ 7', 7 => 'Chủ nhật'];

        $dates = [];
        for ($offset = 0; $offset < $days; $offset++) {
            $d = $nowLocal->addDays($offset);
            $dates[] = [
                'key' => $d->toDateString(),
                'dow' => $dowMap[$d->dayOfWeekIso],
                'day' => $d->format('d/m'),
                'label' => $offset === 0 ? 'Hôm nay' : $labelMap[$d->dayOfWeekIso],
            ];
        }

        return $dates;
    }

    /**
     * Compute dynamic slots by intersecting business hours, staff schedules, breaks,
     * time-offs, service buffers, and max bookings per staff slot.
     *
     * @return array<int, array{time: string, utc: string, start_at_utc: string, status: string}>
     */
    public function getSlotsForDate(
        string $dateKey,
        string $timezone,
        Service $service,
        int $staffId,
        ?int $excludeBookingId = null,
        ?CarbonImmutable $nowUtc = null,
    ): array {
        $now = ($nowUtc ?? CarbonImmutable::now('UTC'))->utc();
        $staff = StaffProfile::query()
            ->whereKey($staffId)
            ->where('is_active', true)
            ->first();

        if ($staff === null || ! $staff->services()->whereKey($service->id)->exists()) {
            return [];
        }

        $business = Business::query()->find($staff->business_id);
        $interval = max(15, (int) ($business?->slot_interval_minutes ?: 30));
        $maxPerSlot = max(1, (int) ($business?->max_bookings_per_staff_slot ?: 1));

        $dayLocal = CarbonImmutable::parse($dateKey . ' 00:00:00', $timezone);
        $dow = $dayLocal->dayOfWeek;

        $businessHour = BusinessHour::query()
            ->where('business_id', $staff->business_id)
            ->where('day_of_week', $dow)
            ->first();

        if ($businessHour === null || ! $businessHour->is_open || ! $businessHour->open_time || ! $businessHour->close_time) {
            return [];
        }

        $staffSchedule = StaffSchedule::query()
            ->where('staff_profile_id', $staff->id)
            ->where('day_of_week', $dow)
            ->first();

        if ($staffSchedule === null || ! $staffSchedule->is_working || ! $staffSchedule->start_time || ! $staffSchedule->end_time) {
            return [];
        }

        $windowStartStr = max($businessHour->open_time, $staffSchedule->start_time);
        $windowEndStr = min($businessHour->close_time, $staffSchedule->end_time);

        $windowStartLocal = CarbonImmutable::parse($dateKey . ' ' . $windowStartStr, $timezone);
        $windowEndLocal = CarbonImmutable::parse($dateKey . ' ' . $windowEndStr, $timezone);
        if ($windowEndLocal->lessThanOrEqualTo($windowStartLocal)) {
            return [];
        }

        $breakStartLocal = ($staffSchedule->break_start_time && $staffSchedule->break_end_time)
            ? CarbonImmutable::parse($dateKey . ' ' . $staffSchedule->break_start_time, $timezone)
            : null;
        $breakEndLocal = ($staffSchedule->break_start_time && $staffSchedule->break_end_time)
            ? CarbonImmutable::parse($dateKey . ' ' . $staffSchedule->break_end_time, $timezone)
            : null;

        $dayStartUtc = $dayLocal->utc();
        $dayEndUtc = $dayLocal->addDay()->utc();

        $timeOffs = TimeOff::query()
            ->where('business_id', $staff->business_id)
            ->where(function ($q) use ($staff): void {
                $q->whereNull('staff_profile_id')
                    ->orWhere('staff_profile_id', $staff->id);
            })
            ->where('start_at_utc', '<', $dayEndUtc)
            ->where('end_at_utc', '>', $dayStartUtc)
            ->get(['start_at_utc', 'end_at_utc']);

        $bookings = Booking::query()
            ->where('staff_profile_id', $staffId)
            ->when($excludeBookingId !== null, fn ($q) => $q->whereKeyNot($excludeBookingId))
            ->where(function ($query) use ($now): void {
                $query->where('status', BookingStatus::Confirmed->value)
                    ->orWhere(function ($pending) use ($now): void {
                        $pending->where('status', BookingStatus::PendingPayment->value)
                            ->where('hold_expires_at', '>', $now);
                    });
            })
            ->where('start_at_utc', '<', $dayEndUtc)
            ->where('end_at_utc', '>', $dayStartUtc)
            ->get(['start_at_utc', 'end_at_utc', 'status']);

        $totalSpanMinutes = $service->duration_minutes + $service->buffer_after_minutes;
        $slots = [];
        $cursor = $windowStartLocal;

        while ($cursor->addMinutes($service->duration_minutes)->lessThanOrEqualTo($windowEndLocal)) {
            $slotStartLocal = $cursor;
            $slotEndLocal = $cursor->addMinutes($service->duration_minutes);
            $slotStartUtc = $slotStartLocal->utc();
            $checkStartUtc = $slotStartUtc->subMinutes($service->buffer_before_minutes);
            $slotEndUtc = $slotStartUtc->addMinutes($totalSpanMinutes);

            $cursor = $cursor->addMinutes($interval);

            // Skip slots already in the past.
            if ($slotStartUtc->lessThanOrEqualTo($now)) {
                continue;
            }

            // Skip slots touching staff break window.
            if ($breakStartLocal && $breakEndLocal && $slotStartLocal->lt($breakEndLocal) && $slotEndLocal->gt($breakStartLocal)) {
                continue;
            }

            // Skip slots touching business-wide or staff time-offs.
            $blockedByTimeOff = false;
            foreach ($timeOffs as $off) {
                if ($off->start_at_utc->lt($slotEndUtc) && $off->end_at_utc->gt($checkStartUtc)) {
                    $blockedByTimeOff = true;
                    break;
                }
            }
            if ($blockedByTimeOff) {
                continue;
            }

            $overlappingConfirmed = 0;
            $overlappingHeld = 0;
            foreach ($bookings as $booking) {
                if ($booking->start_at_utc->lt($slotEndUtc) && $booking->end_at_utc->gt($checkStartUtc)) {
                    if ($booking->status === BookingStatus::Confirmed) {
                        $overlappingConfirmed++;
                    } else {
                        $overlappingHeld++;
                    }
                }
            }

            $status = 'available';
            if (($overlappingConfirmed + $overlappingHeld) >= $maxPerSlot) {
                $status = $overlappingConfirmed >= $maxPerSlot ? 'booked' : 'held';
            }

            $slots[] = [
                'time' => $slotStartLocal->format('H:i'),
                'utc' => $slotStartUtc->format('H:i'),
                'start_at_utc' => $slotStartUtc->toIso8601String(),
                'status' => $status,
            ];
        }

        return $slots;
    }

    /**
     * Validate whether a specific start_at_utc falls within business hours, staff schedule,
     * outside breaks and time-offs. Returns null if valid, or a Vietnamese error message.
     */
    public function validateSlotAllowed(
        StaffProfile $staff,
        Service $service,
        CarbonImmutable $startAtUtc,
        string $timezone,
    ): ?string {
        $startLocal = $startAtUtc->setTimezone($timezone);
        $endLocal = $startLocal->addMinutes($service->duration_minutes);
        $dateKey = $startLocal->toDateString();
        $dow = $startLocal->dayOfWeek;

        $businessHour = BusinessHour::query()
            ->where('business_id', $staff->business_id)
            ->where('day_of_week', $dow)
            ->first();

        if ($businessHour !== null) {
            if (! $businessHour->is_open || ! $businessHour->open_time || ! $businessHour->close_time) {
                return 'Cửa hàng không mở cửa vào ngày này.';
            }
            $openLocal = CarbonImmutable::parse($dateKey . ' ' . $businessHour->open_time, $timezone);
            $closeLocal = CarbonImmutable::parse($dateKey . ' ' . $businessHour->close_time, $timezone);
            if ($startLocal->lt($openLocal) || $endLocal->gt($closeLocal)) {
                return 'Khung giờ nằm ngoài giờ mở cửa của cửa hàng.';
            }
        }

        $schedule = StaffSchedule::query()
            ->where('staff_profile_id', $staff->id)
            ->where('day_of_week', $dow)
            ->first();

        if ($schedule !== null) {
            if (! $schedule->is_working || ! $schedule->start_time || ! $schedule->end_time) {
                return 'Chuyên viên không làm việc vào ngày này.';
            }
            $workStart = CarbonImmutable::parse($dateKey . ' ' . $schedule->start_time, $timezone);
            $workEnd = CarbonImmutable::parse($dateKey . ' ' . $schedule->end_time, $timezone);
            if ($startLocal->lt($workStart) || $endLocal->gt($workEnd)) {
                return 'Khung giờ nằm ngoài ca làm việc của chuyên viên.';
            }
            if ($schedule->break_start_time && $schedule->break_end_time) {
                $breakStart = CarbonImmutable::parse($dateKey . ' ' . $schedule->break_start_time, $timezone);
                $breakEnd = CarbonImmutable::parse($dateKey . ' ' . $schedule->break_end_time, $timezone);
                if ($startLocal->lt($breakEnd) && $endLocal->gt($breakStart)) {
                    return 'Khung giờ trùng với giờ nghỉ trưa của chuyên viên.';
                }
            }
        }

        $checkStartUtc = $startAtUtc->subMinutes($service->buffer_before_minutes);
        $endAtUtc = $startAtUtc->addMinutes($service->duration_minutes + $service->buffer_after_minutes);
        $hasTimeOff = TimeOff::query()
            ->where('business_id', $staff->business_id)
            ->where(function ($q) use ($staff): void {
                $q->whereNull('staff_profile_id')
                    ->orWhere('staff_profile_id', $staff->id);
            })
            ->where('start_at_utc', '<', $endAtUtc)
            ->where('end_at_utc', '>', $checkStartUtc)
            ->exists();

        if ($hasTimeOff) {
            return 'Khung giờ trùng lịch nghỉ lễ hoặc ngày nghỉ của chuyên viên.';
        }

        return null;
    }

    public function hasOverlap(
        int $staffId,
        CarbonImmutable $startAtUtc,
        Service $service,
        ?int $excludeBookingId = null,
        ?CarbonImmutable $nowUtc = null,
        int $maxBookingsPerSlot = 1,
    ): bool {
        $now = ($nowUtc ?? CarbonImmutable::now('UTC'))->utc();
        $checkStartUtc = $startAtUtc->subMinutes($service->buffer_before_minutes);
        $endAtUtc = $startAtUtc->addMinutes($service->duration_minutes + $service->buffer_after_minutes);

        $count = Booking::query()
            ->where('staff_profile_id', $staffId)
            ->when($excludeBookingId !== null, fn ($q) => $q->whereKeyNot($excludeBookingId))
            ->where(function ($query) use ($now): void {
                $query->where('status', BookingStatus::Confirmed->value)
                    ->orWhere(function ($pending) use ($now): void {
                        $pending->where('status', BookingStatus::PendingPayment->value)
                            ->where('hold_expires_at', '>', $now);
                    });
            })
            ->where('start_at_utc', '<', $endAtUtc)
            ->where('end_at_utc', '>', $checkStartUtc)
            ->count();

        return $count >= max(1, $maxBookingsPerSlot);
    }
}
