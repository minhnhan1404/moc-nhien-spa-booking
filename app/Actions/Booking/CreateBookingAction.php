<?php

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Enums\VoucherRedemptionStatus;
use App\Events\SlotBooked;
use App\Events\SlotHeld;
use App\Jobs\GenerateReceiptPdfJob;
use App\Jobs\SendBookingConfirmedMailJob;
use App\Models\Booking;
use App\Models\Service;
use App\Models\StaffProfile;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use App\Services\AvailabilityService;
use App\Services\VoucherService;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class CreateBookingAction
{
    public const HOLD_MINUTES = 15;

    /**
     * Create a booking inside a transaction using canonical lock order:
     * staff_profiles -> vouchers -> bookings.
     *
     * @param  array{
     *     service_id: int,
     *     staff_profile_id: int,
     *     start_at_utc: CarbonImmutable|string,
     *     customer_name: string,
     *     customer_phone: string,
     *     customer_email?: string|null,
     *     user_id?: int|null,
     *     customer_id?: int|null,
     *     voucher_code?: string|null,
     * }  $data
     */
    public function execute(array $data): Booking
    {
        $voucherService = app(VoucherService::class);
        $normalizedVoucherCode = VoucherService::normalizeCode($data['voucher_code'] ?? null);
        $normalizedPhone = PhoneNumber::normalizeLocal((string) PhoneNumber::clean($data['customer_phone']));
        $user = isset($data['user_id']) ? User::query()->find($data['user_id']) : null;

        return DB::transaction(function () use ($data, $voucherService, $normalizedVoucherCode, $normalizedPhone, $user): Booking {
            // Canonical lock order 1: staff_profiles
            $staff = StaffProfile::query()
                ->whereKey($data['staff_profile_id'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->firstOrFail();

            $service = Service::query()
                ->whereKey($data['service_id'])
                ->where('business_id', $staff->business_id)
                ->where('is_active', true)
                ->where('status', 'active')
                ->firstOrFail();

            // Canonical lock order 2: vouchers (only when a voucher code is supplied)
            $voucher = null;
            if ($normalizedVoucherCode !== null) {
                $voucher = Voucher::query()
                    ->where('business_id', $staff->business_id)
                    ->where('code', $normalizedVoucherCode)
                    ->lockForUpdate()
                    ->first();

                if ($voucher === null) {
                    throw new InvalidArgumentException('Mã giảm giá không tồn tại.');
                }
            }

            $startAtUtc = CarbonImmutable::parse($data['start_at_utc'], 'UTC')->utc();
            $checkStartUtc = $startAtUtc->subMinutes($service->buffer_before_minutes);
            $endAtUtc = $startAtUtc->addMinutes($service->duration_minutes + $service->buffer_after_minutes);
            $nowUtc = CarbonImmutable::now('UTC');

            if (! $staff->services()->whereKey($service->id)->exists()) {
                throw new RuntimeException('Chuyên viên hiện không đảm nhận dịch vụ này.');
            }

            $timezone = $staff->business?->timezone ?: 'Asia/Ho_Chi_Minh';
            $scheduleError = app(AvailabilityService::class)->validateSlotAllowed($staff, $service, $startAtUtc, $timezone);
            if ($scheduleError !== null) {
                throw new RuntimeException($scheduleError);
            }

            $maxPerSlot = max(1, (int) ($staff->business?->max_bookings_per_staff_slot ?: 1));
            $overlapCount = Booking::query()
                ->where('staff_profile_id', $staff->id)
                ->where(function ($query) use ($nowUtc): void {
                    $query->where('status', BookingStatus::Confirmed->value)
                        ->orWhere(function ($pending) use ($nowUtc): void {
                            $pending->where('status', BookingStatus::PendingPayment->value)
                                ->where('hold_expires_at', '>', $nowUtc);
                        });
                })
                ->where('start_at_utc', '<', $endAtUtc)
                ->where('end_at_utc', '>', $checkStartUtc)
                ->count();

            if ($overlapCount >= $maxPerSlot) {
                throw new RuntimeException('Khung giờ này vừa có người giữ chỗ hoặc đã kín.');
            }

            $subtotalAmount = $service->totalUnitPrice();
            $discountAmount = 0;

            if ($voucher !== null) {
                try {
                    $discountAmount = $voucherService->evaluate(
                        $voucher,
                        $subtotalAmount,
                        $user,
                        $normalizedPhone,
                        $nowUtc
                    );
                } catch (RuntimeException $e) {
                    throw new InvalidArgumentException($e->getMessage(), 0, $e);
                }
            }

            $baseDeposit = $service->computeDepositAmount();
            $totalAmount = max(0, $subtotalAmount - $discountAmount);
            $depositAmount = min($baseDeposit, $totalAmount);
            $isZeroDue = $totalAmount === 0 || $depositAmount === 0;
            $holdMinutes = (int) ($staff->business?->hold_minutes ?: self::HOLD_MINUTES);

            $initialStatus = $isZeroDue ? BookingStatus::Confirmed : BookingStatus::PendingPayment;
            $redemptionStatus = $isZeroDue ? VoucherRedemptionStatus::Confirmed : VoucherRedemptionStatus::Reserved;

            $booking = Booking::query()->create([
                'business_id' => $staff->business_id,
                'service_id' => $service->id,
                'service_name_snapshot' => $service->name,
                'service_duration_snapshot' => $service->duration_minutes,
                'service_buffer_before_snapshot' => $service->buffer_before_minutes,
                'service_buffer_after_snapshot' => $service->buffer_after_minutes,
                'service_unit_price_snapshot' => $subtotalAmount,
                'service_deposit_snapshot' => $baseDeposit,
                'staff_profile_id' => $staff->id,
                'user_id' => $data['user_id'] ?? null,
                'customer_id' => $data['customer_id'] ?? null,
                'booking_code' => $this->generateBookingCode($startAtUtc),
                'customer_name' => $data['customer_name'],
                'customer_phone' => $data['customer_phone'],
                'customer_email' => $data['customer_email'] ?? null,
                'start_at_utc' => $startAtUtc,
                'end_at_utc' => $endAtUtc,
                'status' => $initialStatus,
                'hold_expires_at' => $isZeroDue ? null : $nowUtc->addMinutes($holdMinutes),
                'subtotal_amount' => $subtotalAmount,
                'discount_amount' => $discountAmount,
                'voucher_id' => $voucher?->id,
                'voucher_code' => $voucher?->code,
                'total_amount' => $totalAmount,
                'deposit_amount' => $depositAmount,
            ]);

            if ($voucher !== null) {
                VoucherRedemption::query()->create([
                    'business_id' => $staff->business_id,
                    'voucher_id' => $voucher->id,
                    'booking_id' => $booking->id,
                    'user_id' => $data['user_id'] ?? null,
                    'customer_phone_normalized' => $normalizedPhone,
                    'discount_amount' => $discountAmount,
                    'status' => $redemptionStatus,
                    'redeemed_at_utc' => $nowUtc,
                ]);
            }

            $booking->statusLogs()->create([
                'from_status' => null,
                'to_status' => $initialStatus->value,
                'reason' => $isZeroDue
                    ? "Tự động xác nhận (ưu đãi {$voucher?->code}, cọc 0đ)"
                    : 'Tạo giữ chỗ mới',
                'changed_by' => $data['user_id'] ?? $data['customer_id'] ?? null,
            ]);

            $timezone = $staff->business?->timezone ?: 'Asia/Ho_Chi_Minh';
            DB::afterCommit(static function () use ($booking, $timezone, $isZeroDue): void {
                if ($isZeroDue) {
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
                        "{$booking->customer_name} đã đặt lịch (ưu đãi {$booking->voucher_code}, cọc 0đ).",
                        $booking->id,
                        "/admin/bookings?q={$booking->booking_code}",
                        "booking_confirmed:{$booking->id}"
                    );
                } else {
                    SlotHeld::dispatch(
                        $booking->staff_profile_id,
                        $booking->start_at_utc,
                        $booking->end_at_utc,
                        $timezone
                    );
                }
            });

            return $booking;
        });
    }

    private function generateBookingCode(CarbonImmutable $startAtUtc): string
    {
        do {
            $code = 'BK-' . $startAtUtc->format('dm') . '-' . Str::upper(Str::random(4));
        } while (Booking::query()->where('booking_code', $code)->exists());

        return $code;
    }
}
