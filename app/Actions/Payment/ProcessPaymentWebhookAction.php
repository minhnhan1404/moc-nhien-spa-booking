<?php

namespace App\Actions\Payment;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Events\SlotBooked;
use App\Jobs\GenerateReceiptPdfJob;
use App\Jobs\SendBookingConfirmedMailJob;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\StaffProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ProcessPaymentWebhookAction
{
    /**
     * Process an idempotent payment webhook while locking staff_profiles -> bookings
     * in the same order as CreateBookingAction to prevent AB-BA deadlocks.
     *
     * @param  array{
     *     event_id: string,
     *     booking_code: string,
     *     gateway_ref: string,
     *     amount: int,
     *     status: string,
     *     provider?: string,
     * }  $payload
     * @return array{outcome: string, http_status: int, booking_status?: string, payment_id?: int}
     */
    public function execute(array $payload): array
    {
        $eventId = $payload['event_id'];
        $provider = $payload['provider'] ?? 'mock';

        // Fast idempotency check before acquiring locks.
        $existingEarly = Payment::query()->where('idempotency_key', $eventId)->first();
        if ($existingEarly !== null) {
            return [
                'outcome' => 'duplicate',
                'http_status' => 200,
                'payment_id' => $existingEarly->id,
            ];
        }

        // Read staff_profile_id outside transaction so we lock staff_profiles -> bookings in canonical order.
        $lookup = Booking::query()
            ->where('booking_code', $payload['booking_code'])
            ->first(['id', 'staff_profile_id']);

        if ($lookup === null) {
            return [
                'outcome' => 'booking_not_found',
                'http_status' => 404,
            ];
        }

        return DB::transaction(function () use ($payload, $eventId, $provider, $lookup): array {
            StaffProfile::query()
                ->whereKey($lookup->staff_profile_id)
                ->lockForUpdate()
                ->firstOrFail();

            $booking = Booking::query()
                ->with(['service', 'business'])
                ->whereKey($lookup->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = Payment::query()->where('idempotency_key', $eventId)->first();
            if ($existing !== null) {
                if ($existing->booking_id !== $booking->id) {
                    throw new RuntimeException('Khóa idempotency không khớp với đơn đặt lịch.');
                }

                return [
                    'outcome' => 'duplicate',
                    'http_status' => 200,
                    'booking_status' => $booking->status->value,
                    'payment_id' => $existing->id,
                ];
            }

            if ((int) $payload['amount'] !== $booking->deposit_amount) {
                Log::warning('Payment webhook amount mismatch', [
                    'booking_code' => $booking->booking_code,
                    'event_id' => $eventId,
                    'provider' => $provider,
                    'expected_amount' => $booking->deposit_amount,
                    'received_amount' => (int) $payload['amount'],
                ]);

                return [
                    'outcome' => 'amount_mismatch',
                    'http_status' => 422,
                    'booking_status' => $booking->status->value,
                ];
            }

            $nowUtc = CarbonImmutable::now('UTC');

            if ($payload['status'] === 'failed') {
                $payment = Payment::query()->create([
                    'booking_id' => $booking->id,
                    'type' => PaymentType::Deposit,
                    'status' => PaymentStatus::Failed,
                    'amount' => (int) $payload['amount'],
                    'provider' => $provider,
                    'gateway_ref' => $payload['gateway_ref'],
                    'idempotency_key' => $eventId,
                    'paid_at_utc' => null,
                    'meta' => ['event_id' => $eventId, 'webhook_status' => 'failed'],
                ]);

                return [
                    'outcome' => 'recorded_failed',
                    'http_status' => 200,
                    'booking_status' => $booking->status->value,
                    'payment_id' => $payment->id,
                ];
            }

            $isUnexpiredPending = $booking->status === BookingStatus::PendingPayment
                && $booking->hold_expires_at !== null
                && $booking->hold_expires_at->isFuture();

            $isLatePayment = $booking->status === BookingStatus::Expired
                || ($booking->status === BookingStatus::PendingPayment && ! $isUnexpiredPending);

            // Always persist append-only proof that funds were received.
            $payment = Payment::query()->create([
                'booking_id' => $booking->id,
                'type' => PaymentType::Deposit,
                'status' => PaymentStatus::Succeeded,
                'amount' => (int) $payload['amount'],
                'provider' => $provider,
                'gateway_ref' => $payload['gateway_ref'],
                'idempotency_key' => $eventId,
                'paid_at_utc' => $nowUtc,
                'meta' => [
                    'event_id' => $eventId,
                    'webhook_status' => 'succeeded',
                    'late_payment' => $isLatePayment,
                ],
            ]);

            if ($isUnexpiredPending) {
                $fromStatus = $booking->status->value;
                $booking->update([
                    'status' => BookingStatus::Confirmed,
                    'hold_expires_at' => null,
                ]);
                if ($booking->voucher_id !== null) {
                    app(\App\Services\VoucherService::class)->confirmForBooking($booking);
                }
                $booking->statusLogs()->create([
                    'from_status' => $fromStatus,
                    'to_status' => BookingStatus::Confirmed->value,
                    'reason' => "Webhook xác nhận thanh toán cọc ({$provider}: {$payload['gateway_ref']})",
                    'changed_by' => null,
                ]);

                $timezone = $booking->business?->timezone ?: 'Asia/Ho_Chi_Minh';
                DB::afterCommit(static function () use ($booking, $timezone): void {
                    SlotBooked::dispatch(
                        $booking->staff_profile_id,
                        $booking->start_at_utc,
                        $booking->end_at_utc,
                        $timezone
                    );
                    if (! empty($booking->customer_email)) {
                        Bus::chain([
                            new GenerateReceiptPdfJob($booking->id),
                            new SendBookingConfirmedMailJob($booking->id),
                        ])->dispatch();
                    } else {
                        GenerateReceiptPdfJob::dispatch($booking->id);
                    }
                    app(\App\Services\AdminNotificationService::class)->record(
                        $booking->business_id,
                        'booking_confirmed',
                        "Đơn {$booking->booking_code} đã xác nhận",
                        "{$booking->customer_name} đã hoàn tất đặt cọc qua webhook.",
                        $booking->id,
                        "/admin/bookings?q={$booking->booking_code}",
                        "booking_confirmed:{$booking->id}"
                    );
                });

                return [
                    'outcome' => 'confirmed',
                    'http_status' => 200,
                    'booking_status' => BookingStatus::Confirmed->value,
                    'payment_id' => $payment->id,
                ];
            }

            if ($isLatePayment) {
                $fromStatus = $booking->status->value;
                $checkStartUtc = CarbonImmutable::instance($booking->start_at_utc)
                    ->subMinutes($booking->service->buffer_before_minutes);
                $endAtUtc = CarbonImmutable::instance($booking->end_at_utc);

                $hasOverlap = Booking::query()
                    ->where('staff_profile_id', $booking->staff_profile_id)
                    ->whereKeyNot($booking->id)
                    ->where(function ($query) use ($nowUtc): void {
                        $query->where('status', BookingStatus::Confirmed->value)
                            ->orWhere(function ($pending) use ($nowUtc): void {
                                $pending->where('status', BookingStatus::PendingPayment->value)
                                    ->where('hold_expires_at', '>', $nowUtc);
                            });
                    })
                    ->where('start_at_utc', '<', $endAtUtc)
                    ->where('end_at_utc', '>', $checkStartUtc)
                    ->exists();

                if ($hasOverlap) {
                    $booking->update(['status' => BookingStatus::LatePaymentReview]);
                    $booking->statusLogs()->create([
                        'from_status' => $fromStatus,
                        'to_status' => BookingStatus::LatePaymentReview->value,
                        'reason' => "Thanh toán trễ khi khung giờ đã có người khác giữ ({$provider}: {$payload['gateway_ref']})",
                        'changed_by' => null,
                    ]);

                    DB::afterCommit(static function () use ($booking): void {
                        app(\App\Services\AdminNotificationService::class)->record(
                            $booking->business_id,
                            'late_payment_review',
                            "Cần rà soát thanh toán trễ · {$booking->booking_code}",
                            "{$booking->customer_name} đã chuyển cọc nhưng khung giờ đã có người khác giữ.",
                            $booking->id,
                            "/admin/bookings?q={$booking->booking_code}",
                            "late_payment_review:{$booking->id}"
                        );
                    });

                    return [
                        'outcome' => 'late_payment_review',
                        'http_status' => 200,
                        'booking_status' => BookingStatus::LatePaymentReview->value,
                        'payment_id' => $payment->id,
                    ];
                }

                $booking->update([
                    'status' => BookingStatus::Confirmed,
                    'hold_expires_at' => null,
                ]);
                if ($booking->voucher_id !== null) {
                    app(\App\Services\VoucherService::class)->confirmForBooking($booking);
                }
                $booking->statusLogs()->create([
                    'from_status' => $fromStatus,
                    'to_status' => BookingStatus::Confirmed->value,
                    'reason' => "recovered_from_late_payment ({$provider}: {$payload['gateway_ref']})",
                    'changed_by' => null,
                ]);

                $timezone = $booking->business?->timezone ?: 'Asia/Ho_Chi_Minh';
                DB::afterCommit(static function () use ($booking, $timezone): void {
                    SlotBooked::dispatch(
                        $booking->staff_profile_id,
                        $booking->start_at_utc,
                        $booking->end_at_utc,
                        $timezone
                    );
                    if (! empty($booking->customer_email)) {
                        Bus::chain([
                            new GenerateReceiptPdfJob($booking->id),
                            new SendBookingConfirmedMailJob($booking->id),
                        ])->dispatch();
                    } else {
                        GenerateReceiptPdfJob::dispatch($booking->id);
                    }
                    app(\App\Services\AdminNotificationService::class)->record(
                        $booking->business_id,
                        'booking_confirmed',
                        "Đơn {$booking->booking_code} đã xác nhận",
                        "{$booking->customer_name} đã hoàn tất đặt cọc qua webhook.",
                        $booking->id,
                        "/admin/bookings?q={$booking->booking_code}",
                        "booking_confirmed:{$booking->id}"
                    );
                });

                return [
                    'outcome' => 'recovered_from_late_payment',
                    'http_status' => 200,
                    'booking_status' => BookingStatus::Confirmed->value,
                    'payment_id' => $payment->id,
                ];
            }

            return [
                'outcome' => 'already_processed',
                'http_status' => 200,
                'booking_status' => $booking->status->value,
                'payment_id' => $payment->id,
            ];
        });
    }
}
