<?php

namespace App\Actions\Payment;

use App\Contracts\PaymentGateway;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Booking;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PayBookingDepositAction
{
    public function __construct(
        private readonly PaymentGateway $gateway,
    ) {}

    public function execute(string $bookingCode, string $idempotencyKey): Payment
    {
        return DB::transaction(function () use ($bookingCode, $idempotencyKey): Payment {
            // Lock booking row so concurrent payment requests serialize safely.
            $booking = Booking::query()
                ->where('booking_code', $bookingCode)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = Payment::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                if ($existing->booking_id !== $booking->id) {
                    throw new RuntimeException('Khóa idempotency không hợp lệ cho đơn đặt lịch này.');
                }

                return $existing;
            }

            if ($booking->status !== BookingStatus::PendingPayment) {
                throw new RuntimeException('Đơn đặt lịch không ở trạng thái chờ thanh toán.');
            }

            $nowUtc = CarbonImmutable::now('UTC');
            if ($booking->hold_expires_at === null || $booking->hold_expires_at->lessThanOrEqualTo($nowUtc)) {
                throw new RuntimeException('Thời gian giữ chỗ đã hết hạn. Vui lòng chọn lại khung giờ mới.');
            }

            // Always charge server-computed deposit amount; never trust client input.
            $amount = $booking->deposit_amount;
            $charge = $this->gateway->chargeDeposit($booking, $amount, $idempotencyKey);

            $payment = Payment::query()->create([
                'booking_id' => $booking->id,
                'type' => PaymentType::Deposit,
                'status' => PaymentStatus::Succeeded,
                'amount' => $amount,
                'provider' => $charge['provider'],
                'gateway_ref' => $charge['gateway_ref'],
                'idempotency_key' => $idempotencyKey,
                'paid_at_utc' => $charge['paid_at_utc'],
                'meta' => $charge['meta'],
            ]);

            $booking->update([
                'status' => BookingStatus::Confirmed,
                'hold_expires_at' => null,
            ]);

            if ($booking->voucher_id !== null) {
                app(\App\Services\VoucherService::class)->confirmForBooking($booking);
            }

            $booking->statusLogs()->create([
                'from_status' => BookingStatus::PendingPayment->value,
                'to_status' => BookingStatus::Confirmed->value,
                'reason' => "Thanh toán cọc thành công ({$charge['provider']}: {$charge['gateway_ref']})",
                'changed_by' => $booking->customer_id,
            ]);

            DB::afterCommit(static function () use ($booking): void {
                app(\App\Services\AdminNotificationService::class)->record(
                    $booking->business_id,
                    'booking_confirmed',
                    "Đơn {$booking->booking_code} đã xác nhận",
                    "{$booking->customer_name} đã thanh toán cọc thành công.",
                    $booking->id,
                    "/admin/bookings?q={$booking->booking_code}",
                    "booking_confirmed:{$booking->id}"
                );
            });

            return $payment;
        });
    }
}
