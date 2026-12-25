<?php

namespace App\Actions\Payment;

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Booking;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use RuntimeException;

// shortcut: Mock refund driver cho P4-04, thay bang API hoan tien PayOS/VNPay sau
class IssueRefundAction
{
    public function refundableBalance(Booking $booking): int
    {
        $paidDeposits = (int) Payment::query()
            ->where('booking_id', $booking->id)
            ->where('type', PaymentType::Deposit->value)
            ->where('status', PaymentStatus::Succeeded->value)
            ->sum('amount');

        $alreadyRefundedOrPending = (int) Payment::query()
            ->where('booking_id', $booking->id)
            ->where('type', PaymentType::Refund->value)
            ->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Succeeded->value])
            ->sum('amount');

        return max(0, $paidDeposits - $alreadyRefundedOrPending);
    }

    public function execute(Booking $booking, int $refundAmount, string $idempotencyKey, ?string $reason = null): Payment
    {
        $existing = Payment::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing !== null) {
            if ($existing->booking_id !== $booking->id) {
                throw new RuntimeException('Khóa idempotency hoàn tiền không hợp lệ.');
            }

            return $existing;
        }

        if ($refundAmount <= 0) {
            throw new RuntimeException('Số tiền hoàn phải lớn hơn 0.');
        }

        $balance = $this->refundableBalance($booking);
        if ($refundAmount > $balance) {
            throw new RuntimeException('Số tiền hoàn vượt quá số dư cọc có thể hoàn.');
        }

        return Payment::query()->create([
            'booking_id' => $booking->id,
            'type' => PaymentType::Refund,
            'status' => PaymentStatus::Succeeded,
            'amount' => $refundAmount,
            'provider' => 'mock',
            'gateway_ref' => 'REF-' . Str::upper(Str::random(10)),
            'idempotency_key' => $idempotencyKey,
            'paid_at_utc' => CarbonImmutable::now('UTC'),
            'meta' => [
                'driver' => 'mock',
                'booking_code' => $booking->booking_code,
                'reason' => $reason,
            ],
        ]);
    }
}
