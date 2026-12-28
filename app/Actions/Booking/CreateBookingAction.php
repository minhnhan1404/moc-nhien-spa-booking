<?php

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Events\SlotHeld;
use App\Models\Booking;
use App\Models\Service;
use App\Models\StaffProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class CreateBookingAction
{
    public const HOLD_MINUTES = 15;

    /**
     * Create a pending_payment booking inside a transaction while locking the staff row
     * to serialize concurrent requests for the same staff member.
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
     * }  $data
     */
    public function execute(array $data): Booking
    {
        return DB::transaction(function () use ($data): Booking {
            // Lock the parent staff row so concurrent bookings for this staff serialize.
            $staff = StaffProfile::query()
                ->whereKey($data['staff_profile_id'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->firstOrFail();

            $service = Service::query()
                ->whereKey($data['service_id'])
                ->where('business_id', $staff->business_id)
                ->where('is_active', true)
                ->firstOrFail();

            $startAtUtc = CarbonImmutable::parse($data['start_at_utc'], 'UTC')->utc();
            // Buffer after is included in end_at_utc; buffer before shifts only the overlap lower bound.
            $checkStartUtc = $startAtUtc->subMinutes($service->buffer_before_minutes);
            $endAtUtc = $startAtUtc->addMinutes($service->duration_minutes + $service->buffer_after_minutes);
            $nowUtc = CarbonImmutable::now('UTC');

            $hasOverlap = Booking::query()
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
                ->exists();

            if ($hasOverlap) {
                throw new RuntimeException('Khung giờ này vừa có người giữ chỗ hoặc đã kín.');
            }

            $booking = Booking::query()->create([
                'business_id' => $staff->business_id,
                'service_id' => $service->id,
                'staff_profile_id' => $staff->id,
                'user_id' => $data['user_id'] ?? null,
                'customer_id' => $data['customer_id'] ?? null,
                'booking_code' => $this->generateBookingCode($startAtUtc),
                'customer_name' => $data['customer_name'],
                'customer_phone' => $data['customer_phone'],
                'customer_email' => $data['customer_email'] ?? null,
                'start_at_utc' => $startAtUtc,
                'end_at_utc' => $endAtUtc,
                'status' => BookingStatus::PendingPayment,
                'hold_expires_at' => $nowUtc->addMinutes(self::HOLD_MINUTES),
                'total_amount' => $service->price,
                'deposit_amount' => $service->computeDepositAmount(),
            ]);

            $booking->statusLogs()->create([
                'from_status' => null,
                'to_status' => BookingStatus::PendingPayment->value,
                'reason' => 'Tạo giữ chỗ mới',
                'changed_by' => $data['user_id'] ?? $data['customer_id'] ?? null,
            ]);

            $timezone = $staff->business?->timezone ?: 'Asia/Ho_Chi_Minh';
            DB::afterCommit(static function () use ($booking, $timezone): void {
                SlotHeld::dispatch(
                    $booking->staff_profile_id,
                    $booking->start_at_utc,
                    $booking->end_at_utc,
                    $timezone
                );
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
