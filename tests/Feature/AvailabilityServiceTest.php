<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use App\Models\BusinessHour;
use App\Models\Service;
use App\Models\StaffProfile;
use App\Models\StaffSchedule;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AvailabilityServiceTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;
    private Service $service;
    private StaffProfile $staff;
    private AvailabilityService $availability;

    protected function setUp(): void
    {
        parent::setUp();

        $this->business = Business::query()->create([
            'name' => 'Mộc Nhiên Spa',
            'timezone' => 'Asia/Ho_Chi_Minh',
            'slot_interval_minutes' => 60,
        ]);

        $this->service = Service::query()->create([
            'business_id' => $this->business->id,
            'name' => 'Gội Đầu 60p',
            'duration_minutes' => 60,
            'buffer_before_minutes' => 10,
            'buffer_after_minutes' => 15,
            'price' => 350000,
            'deposit_type' => 'fixed',
            'deposit_value' => 100000,
        ]);

        $this->staff = StaffProfile::query()->create([
            'business_id' => $this->business->id,
            'name' => 'Ngọc Hân',
            'role_title' => 'KTV',
            'initials' => 'NH',
        ]);

        $this->staff->services()->attach($this->service->id);
        for ($dow = 0; $dow <= 6; $dow++) {
            BusinessHour::query()->create([
                'business_id' => $this->business->id,
                'day_of_week' => $dow,
                'is_open' => true,
                'open_time' => '08:30:00',
                'close_time' => '21:00:00',
            ]);
            StaffSchedule::query()->create([
                'staff_profile_id' => $this->staff->id,
                'day_of_week' => $dow,
                'is_working' => true,
                'start_time' => '08:30:00',
                'end_time' => '21:00:00',
            ]);
        }

        $this->availability = new AvailabilityService();
    }

    private function seedBooking(string $code, string $startUtc, string $endUtc, BookingStatus $status, ?string $holdExpiresUtc = null): Booking
    {
        return Booking::query()->create([
            'business_id' => $this->business->id,
            'service_id' => $this->service->id,
            'staff_profile_id' => $this->staff->id,
            'booking_code' => $code,
            'customer_name' => 'Khách Test',
            'customer_phone' => '0901234567',
            'start_at_utc' => CarbonImmutable::parse($startUtc, 'UTC'),
            'end_at_utc' => CarbonImmutable::parse($endUtc, 'UTC'),
            'status' => $status,
            'hold_expires_at' => $holdExpiresUtc ? CarbonImmutable::parse($holdExpiresUtc, 'UTC') : null,
            'total_amount' => $this->service->price,
            'deposit_amount' => 100000,
        ]);
    }

    public function test_marks_confirmed_unexpired_hold_and_ignores_expired_hold(): void
    {
        $now = CarbonImmutable::parse('2026-12-28 00:00:00', 'UTC');

        // 08:30 GMT+7 = 01:30 UTC (confirmed -> booked)
        $this->seedBooking('BK-CONF', '2026-12-28 01:30:00', '2026-12-28 02:45:00', BookingStatus::Confirmed);
        // 10:30 GMT+7 = 03:30 UTC (unexpired pending_payment -> held)
        $this->seedBooking('BK-HELD', '2026-12-28 03:30:00', '2026-12-28 04:45:00', BookingStatus::PendingPayment, '2026-12-28 00:10:00');
        // 13:30 GMT+7 = 06:30 UTC (expired pending_payment -> available)
        $this->seedBooking('BK-EXP', '2026-12-28 06:30:00', '2026-12-28 07:45:00', BookingStatus::PendingPayment, '2026-12-27 23:59:00');

        $slots = collect($this->availability->getSlotsForDate('2026-12-28', 'Asia/Ho_Chi_Minh', $this->service, $this->staff->id, null, $now))
            ->keyBy('time');

        $this->assertSame('booked', $slots['08:30']['status']);
        // 09:30 GMT+7 = 02:30 UTC; buffer_before 10m -> checkStart 02:20 < 02:45 -> blocked by BK-CONF!
        $this->assertSame('booked', $slots['09:30']['status']);
        $this->assertSame('held', $slots['10:30']['status']);
        $this->assertSame('available', $slots['13:30']['status']);
    }

    public function test_respects_utc_to_gmt7_day_boundary(): void
    {
        $now = CarbonImmutable::parse('2026-12-27 00:00:00', 'UTC');
        // 2026-12-28 01:30 UTC = 2026-12-28 08:30 GMT+7 (belongs to Dec 28, NOT Dec 27)
        $this->seedBooking('BK-NEXT', '2026-12-28 01:30:00', '2026-12-28 02:45:00', BookingStatus::Confirmed);

        $dec27 = collect($this->availability->getSlotsForDate('2026-12-27', 'Asia/Ho_Chi_Minh', $this->service, $this->staff->id, null, $now));
        $this->assertTrue($dec27->every(fn ($s) => $s['status'] === 'available'));

        $dec28 = collect($this->availability->getSlotsForDate('2026-12-28', 'Asia/Ho_Chi_Minh', $this->service, $this->staff->id, null, $now))
            ->keyBy('time');
        $this->assertSame('booked', $dec28['08:30']['status']);
    }

    public function test_exclude_booking_id_frees_own_slot_for_reschedule(): void
    {
        $now = CarbonImmutable::parse('2026-12-28 00:00:00', 'UTC');
        // 07:30 UTC = 14:30 GMT+7 (matches 60m interval from 08:30)
        $own = $this->seedBooking('BK-OWN', '2026-12-28 07:30:00', '2026-12-28 08:45:00', BookingStatus::Confirmed);

        $withOwn = collect($this->availability->getSlotsForDate('2026-12-28', 'Asia/Ho_Chi_Minh', $this->service, $this->staff->id, null, $now))
            ->keyBy('time');
        $this->assertSame('booked', $withOwn['14:30']['status']);

        $withoutOwn = collect($this->availability->getSlotsForDate('2026-12-28', 'Asia/Ho_Chi_Minh', $this->service, $this->staff->id, $own->id, $now))
            ->keyBy('time');
        $this->assertSame('available', $withoutOwn['14:30']['status']);
    }
}
