<?php

namespace App\Services;

use App\Enums\VoucherDiscountType;
use App\Enums\VoucherRedemptionStatus;
use App\Models\Booking;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use Carbon\CarbonImmutable;
use RuntimeException;

class VoucherService
{
    public static function normalizeCode(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        $normalized = strtoupper(trim($code));

        return $normalized === '' ? null : $normalized;
    }

    public function evaluate(
        Voucher $voucher,
        int $subtotalAmount,
        ?User $user,
        ?string $normalizedPhone,
        CarbonImmutable $nowUtc,
        bool $isPreview = false,
    ): int {
        if (! $voucher->is_active) {
            throw new RuntimeException('Mã giảm giá đã ngừng hoạt động.');
        }

        if ($voucher->starts_at_utc !== null && $nowUtc->lt($voucher->starts_at_utc)) {
            throw new RuntimeException('Mã giảm giá chưa đến thời gian áp dụng.');
        }

        if ($voucher->expires_at_utc !== null && $nowUtc->gt($voucher->expires_at_utc)) {
            throw new RuntimeException('Mã giảm giá đã hết hạn.');
        }

        if ($subtotalAmount < $voucher->min_order_amount) {
            $minFormatted = number_format($voucher->min_order_amount, 0, ',', '.');
            throw new RuntimeException("Đơn tối thiểu để áp dụng mã này là {$minFormatted}đ.");
        }

        if ($voucher->min_tier !== null) {
            if ($user === null) {
                throw new RuntimeException("Mã {$voucher->code} chỉ dành cho khách hàng thành viên ({$voucher->min_tier->label()} trở lên). Vui lòng đăng nhập.");
            }

            if (! $user->hasVerifiedEmail()) {
                throw new RuntimeException("Vui lòng xác thực email trước khi sử dụng mã ưu đãi thành viên {$voucher->code}.");
            }

            $userRank = ($user->membership_tier ?? \App\Enums\MembershipTier::Member)->rank();
            if ($userRank < $voucher->min_tier->rank()) {
                throw new RuntimeException("Mã {$voucher->code} yêu cầu hạng thành viên {$voucher->min_tier->label()} trở lên.");
            }
        }

        if ($voucher->usage_limit !== null) {
            $usedTotal = VoucherRedemption::query()
                ->where('voucher_id', $voucher->id)
                ->whereIn('status', [
                    VoucherRedemptionStatus::Reserved->value,
                    VoucherRedemptionStatus::Confirmed->value,
                ])
                ->count();

            if ($usedTotal >= $voucher->usage_limit) {
                throw new RuntimeException('Mã giảm giá đã hết lượt sử dụng.');
            }
        }

        if ($voucher->per_user_limit !== null) {
            $shouldCheckPerUser = $user !== null || ($normalizedPhone !== null && $normalizedPhone !== '');
            if (! $isPreview || $shouldCheckPerUser) {
                $usedByCustomer = VoucherRedemption::query()
                    ->where('voucher_id', $voucher->id)
                    ->whereIn('status', [
                        VoucherRedemptionStatus::Reserved->value,
                        VoucherRedemptionStatus::Confirmed->value,
                    ])
                    ->when(
                        $user !== null,
                        fn ($q) => $q->where('user_id', $user->id),
                        fn ($q) => $q->where('customer_phone_normalized', $normalizedPhone)
                    )
                    ->count();

                if ($usedByCustomer >= $voucher->per_user_limit) {
                    throw new RuntimeException('Bạn đã sử dụng hết lượt cho mã giảm giá này.');
                }
            }
        }

        $discount = match ($voucher->discount_type) {
            VoucherDiscountType::Fixed => min($voucher->discount_value, $subtotalAmount),
            VoucherDiscountType::Percent => (function () use ($voucher, $subtotalAmount): int {
                $raw = (int) floor(($subtotalAmount * $voucher->discount_value) / 100);
                if ($voucher->max_discount_amount !== null) {
                    $raw = min($raw, $voucher->max_discount_amount);
                }

                return min($raw, $subtotalAmount);
            })(),
        };

        return max(0, min($subtotalAmount, $discount));
    }

    public function confirmForBooking(Booking $booking): void
    {
        VoucherRedemption::query()
            ->where('booking_id', $booking->id)
            ->where('status', VoucherRedemptionStatus::Reserved->value)
            ->update(['status' => VoucherRedemptionStatus::Confirmed->value]);
    }

    public function releaseForBooking(Booking $booking, CarbonImmutable $nowUtc): void
    {
        VoucherRedemption::query()
            ->where('booking_id', $booking->id)
            ->whereIn('status', [
                VoucherRedemptionStatus::Reserved->value,
                VoucherRedemptionStatus::Confirmed->value,
            ])
            ->update([
                'status' => VoucherRedemptionStatus::Released->value,
                'released_at_utc' => $nowUtc,
            ]);
    }

    /**
     * List active, unexpired vouchers eligible for the given user (by min_tier).
     *
     * @return array<int, array{code: string, name: string, description: ?string, min_order_amount: int, min_tier: ?string, min_tier_label: ?string}>
     */
    public function availableForUser(int $businessId, ?User $user, ?CarbonImmutable $nowUtc = null): array
    {
        $now = ($nowUtc ?? CarbonImmutable::now('UTC'))->utc();
        $userRank = $user !== null
            ? ($user->membership_tier ?? \App\Enums\MembershipTier::Member)->rank()
            : null;

        return Voucher::query()
            ->where('business_id', $businessId)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at_utc')->orWhere('starts_at_utc', '<=', $now))
            ->where(fn ($q) => $q->whereNull('expires_at_utc')->orWhere('expires_at_utc', '>=', $now))
            ->orderBy('id')
            ->get()
            ->filter(function (Voucher $v) use ($user, $userRank): bool {
                if ($v->min_tier === null) {
                    return true;
                }
                if ($user === null || $userRank === null) {
                    return false;
                }

                return $userRank >= $v->min_tier->rank();
            })
            ->map(fn (Voucher $v): array => [
                'code' => $v->code,
                'name' => $v->name,
                'description' => $v->description,
                'min_order_amount' => $v->min_order_amount,
                'min_tier' => $v->min_tier?->value,
                'min_tier_label' => $v->min_tier?->label(),
            ])
            ->values()
            ->all();
    }
}
