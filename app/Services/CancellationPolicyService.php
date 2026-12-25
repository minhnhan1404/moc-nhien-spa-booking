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
}
