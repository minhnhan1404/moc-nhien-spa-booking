<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Service;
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
     * Return time slots for a local date, marking confirmed as booked and unexpired holds as held.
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
        $dayStartUtc = CarbonImmutable::parse($dateKey . ' 00:00:00', $timezone)->utc();
        $dayEndUtc = $dayStartUtc->addDay();
        $now = ($nowUtc ?? CarbonImmutable::now('UTC'))->utc();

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

        $slots = [];
        foreach (self::BASE_TIMES as $time) {
            $slotStartLocal = CarbonImmutable::parse($dateKey . ' ' . $time, $timezone);
            $slotStartUtc = $slotStartLocal->utc();
            $checkStartUtc = $slotStartUtc->subMinutes($service->buffer_before_minutes);
            $slotEndUtc = $slotStartUtc->addMinutes($service->duration_minutes + $service->buffer_after_minutes);

            $status = 'available';
            foreach ($bookings as $booking) {
                if ($booking->start_at_utc->lt($slotEndUtc) && $booking->end_at_utc->gt($checkStartUtc)) {
                    if ($booking->status === BookingStatus::Confirmed) {
                        $status = 'booked';
                        break;
                    }
                    $status = 'held';
                }
            }

            $slots[] = [
                'time' => $time,
                'utc' => $slotStartUtc->format('H:i'),
                'start_at_utc' => $slotStartUtc->toIso8601String(),
                'status' => $status,
            ];
        }

        return $slots;
    }

    public function hasOverlap(
        int $staffId,
        CarbonImmutable $startAtUtc,
        Service $service,
        ?int $excludeBookingId = null,
        ?CarbonImmutable $nowUtc = null,
    ): bool {
        $now = ($nowUtc ?? CarbonImmutable::now('UTC'))->utc();
        $checkStartUtc = $startAtUtc->subMinutes($service->buffer_before_minutes);
        $endAtUtc = $startAtUtc->addMinutes($service->duration_minutes + $service->buffer_after_minutes);

        return Booking::query()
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
            ->exists();
    }
}
