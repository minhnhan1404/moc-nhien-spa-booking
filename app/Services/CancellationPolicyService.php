<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\CancellationPolicy;
use Carbon\CarbonImmutable;

class CancellationPolicyService
{
    /**
     * Evaluate refund percentage and VND amount using UTC time and business policy.
     *
     * @return array{hours_before: float, refund_percent: int, refund_amount: int, rule_label: string}
     */
    public function evaluate(Booking $booking, ?int $paidDepositAmount = null, ?CarbonImmutable $atUtc = null): array
    {
        $nowUtc = ($atUtc ?? CarbonImmutable::now('UTC'))->utc();
        $startUtc = CarbonImmutable::instance($booking->start_at_utc)->utc();
        $hoursBefore = round(($startUtc->getTimestamp() - $nowUtc->getTimestamp()) / 3600, 2);

        if ($booking->status !== BookingStatus::Confirmed) {
            return [
                'hours_before' => $hoursBefore,
                'refund_percent' => 0,
                'refund_amount' => 0,
                'rule_label' => 'Đơn chưa thanh toán cọc — không phát sinh hoàn tiền.',
            ];
        }

        $policy = CancellationPolicy::query()
            ->where('business_id', $booking->business_id)
            ->where('is_default', true)
            ->first();

        $fullHours = $policy?->full_refund_hours_before ?? 24;
        $fullPercent = $policy?->full_refund_percent ?? 100;
        $partialHours = $policy?->partial_refund_hours_before ?? 6;
        $partialPercent = $policy?->partial_refund_percent ?? 50;
        $latePercent = $policy?->late_cancel_refund_percent ?? 0;

        $baseAmount = max(0, $paidDepositAmount ?? $booking->deposit_amount);

        if ($hoursBefore >= $fullHours) {
            $percent = $fullPercent;
            $label = "Hủy trước ≥ {$fullHours}h: hoàn {$fullPercent}% cọc.";
        } elseif ($hoursBefore >= $partialHours) {
            $percent = $partialPercent;
            $label = "Hủy trước {$partialHours}h–<{$fullHours}h: hoàn {$partialPercent}% cọc.";
        } else {
            $percent = $latePercent;
            $label = "Hủy trước < {$partialHours}h: hoàn {$latePercent}% cọc.";
        }

        $refundAmount = (int) round(($baseAmount * $percent) / 100);

        return [
            'hours_before' => $hoursBefore,
            'refund_percent' => $percent,
            'refund_amount' => max(0, min($baseAmount, $refundAmount)),
            'rule_label' => $label,
        ];
    }

    /**
     * Evaluate whether a booking is eligible for rescheduling under the default policy.
     *
     * @return array{allowed: bool, reason: ?string, hours_before: float, reschedules_used: int, max_reschedules: int, min_hours_before: int}
     */
    public function evaluateReschedule(Booking $booking, ?CarbonImmutable $atUtc = null): array
    {
        $nowUtc = ($atUtc ?? CarbonImmutable::now('UTC'))->utc();
        $startUtc = CarbonImmutable::instance($booking->start_at_utc)->utc();
        $hoursBefore = round(($startUtc->getTimestamp() - $nowUtc->getTimestamp()) / 3600, 2);

        $policy = CancellationPolicy::query()
            ->where('business_id', $booking->business_id)
            ->where('is_default', true)
            ->first();

        $maxReschedules = $policy?->max_reschedules ?? 1;
        $minHoursBefore = $policy?->reschedule_hours_before ?? 12;
        $reschedulesUsed = $booking->statusLogs()
            ->where('reason', 'like', 'rescheduled:%')
            ->count();

        if ($booking->status !== BookingStatus::Confirmed) {
            return [
                'allowed' => false,
                'reason' => 'Chỉ có thể đổi lịch cho đơn đã xác nhận đặt cọc.',
                'hours_before' => $hoursBefore,
                'reschedules_used' => $reschedulesUsed,
                'max_reschedules' => $maxReschedules,
                'min_hours_before' => $minHoursBefore,
            ];
        }

        if ($reschedulesUsed >= $maxReschedules) {
            return [
                'allowed' => false,
                'reason' => "Đơn này đã đạt giới hạn đổi lịch ({$reschedulesUsed}/{$maxReschedules} lần).",
                'hours_before' => $hoursBefore,
                'reschedules_used' => $reschedulesUsed,
                'max_reschedules' => $maxReschedules,
                'min_hours_before' => $minHoursBefore,
            ];
        }

        if ($hoursBefore < $minHoursBefore) {
            return [
                'allowed' => false,
                'reason' => "Chỉ được đổi lịch trước giờ hẹn ít nhất {$minHoursBefore} giờ.",
                'hours_before' => $hoursBefore,
                'reschedules_used' => $reschedulesUsed,
                'max_reschedules' => $maxReschedules,
                'min_hours_before' => $minHoursBefore,
            ];
        }

        return [
            'allowed' => true,
            'reason' => null,
            'hours_before' => $hoursBefore,
            'reschedules_used' => $reschedulesUsed,
            'max_reschedules' => $maxReschedules,
            'min_hours_before' => $minHoursBefore,
        ];
    }
}
