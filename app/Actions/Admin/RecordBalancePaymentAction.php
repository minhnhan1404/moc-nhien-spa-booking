<?php

namespace App\Actions\Admin;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Booking;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class RecordBalancePaymentAction
{
    public const ALLOWED_METHODS = ['cash', 'bank_transfer', 'card'];

    public function execute(
        int $bookingId,
        string $method,
        ?int $amount,
        string $idempotencyKey,
        ?int $recordedByUserId = null,
        ?string $note = null,
    ): Payment {
        if (! in_array($method, self::ALLOWED_METHODS, true)) {
            throw new InvalidArgumentException('Phương thức thanh toán không hợp lệ.');
        }

        return DB::transaction(function () use ($bookingId, $method, $amount, $idempotencyKey, $recordedByUserId, $note): Payment {
            $booking = Booking::query()
                ->whereKey($bookingId)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = Payment::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                if ($existing->booking_id !== $booking->id) {
                    throw new RuntimeException('Khóa idempotency không khớp với đơn đặt lịch.');
                }

                return $existing;
            }

            if (! in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Completed], true)) {
                throw new RuntimeException('Chỉ có thể thu phần còn lại cho đơn đã xác nhận hoặc hoàn thành.');
            }

            $depositPaid = (int) $booking->payments()
                ->where('type', PaymentType::Deposit->value)
                ->where('status', PaymentStatus::Succeeded->value)
                ->sum('amount');

            $balancePaid = (int) $booking->payments()
                ->where('type', PaymentType::Balance->value)
                ->where('status', PaymentStatus::Succeeded->value)
                ->sum('amount');

            $refundPaid = (int) $booking->payments()
                ->where('type', PaymentType::Refund->value)
                ->where('status', PaymentStatus::Succeeded->value)
                ->sum('amount');

            $netPaid = $depositPaid + $balancePaid - $refundPaid;
            $remainingAmount = max(0, (int) $booking->total_amount - $netPaid);

            if ($remainingAmount <= 0) {
                throw new RuntimeException('Đơn này đã được thanh toán đủ.');
            }

            $chargeAmount = $amount === null ? $remainingAmount : $amount;
            if ($chargeAmount <= 0 || $chargeAmount > $remainingAmount) {
                throw new RuntimeException('Số tiền thu phải lớn hơn 0 và không vượt quá số tiền còn phải thu.');
            }

            return Payment::query()->create([
                'booking_id' => $booking->id,
                'type' => PaymentType::Balance,
                'status' => PaymentStatus::Succeeded,
                'amount' => $chargeAmount,
                'provider' => "in_store_{$method}",
                'gateway_ref' => null,
                'idempotency_key' => $idempotencyKey,
                'paid_at_utc' => CarbonImmutable::now('UTC'),
                'meta' => [
                    'method' => $method,
                    'recorded_by_user_id' => $recordedByUserId,
                    'note' => $note ? mb_substr(trim($note), 0, 255) : null,
                ],
            ]);
        });
    }
}
