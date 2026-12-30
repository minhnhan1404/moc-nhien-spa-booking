<?php

namespace Tests\Feature;

use App\Actions\Booking\CreateBookingAction;
use App\Enums\BookingStatus;
use App\Models\Business;
use App\Models\Service;
use App\Models\StaffProfile;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class CreateBookingActionTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;
    private StaffProfile $staff;
    private Service $fixedService;
    private Service $percentService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->business = Business::query()->create([
            'name' => 'Mộc Nhiên Spa',
            'timezone' => 'Asia/Ho_Chi_Minh',
        ]);

        $this->staff = StaffProfile::query()->create([
            'business_id' => $this->business->id,
            'name' => 'Ngọc Hân',
            'role_title' => 'Chuyên viên Trị liệu',
            'initials' => 'NH',
        ]);

        $this->fixedService = Service::query()->create([
            'business_id' => $this->business->id,
            'name' => 'Gội Đầu Dưỡng Sinh',
            'duration_minutes' => 60,
            'buffer_before_minutes' => 0,
            'buffer_after_minutes' => 15,
            'price' => 350000,
            'deposit_type' => 'fixed',
            'deposit_value' => 100000,
        ]);

        $this->percentService = Service::query()->create([
            'business_id' => $this->business->id,
            'name' => 'Trị Liệu Cổ Vai Gáy',
            'duration_minutes' => 75,
            'buffer_before_minutes' => 10,
            'buffer_after_minutes' => 15,
            'price' => 520000,
            'deposit_type' => 'percent',
            'deposit_value' => 30,
        ]);

        $this->staff->services()->attach([$this->fixedService->id, $this->percentService->id]);
    }

    public function test_creates_pending_booking_with_server_computed_amounts_and_status_log(): void
    {
        $action = new CreateBookingAction();
        $start = CarbonImmutable::parse('2026-12-26 07:00:00', 'UTC');

        $booking = $action->execute([
            'service_id' => $this->percentService->id,
            'staff_profile_id' => $this->staff->id,
            'start_at_utc' => $start,
            'customer_name' => 'Minh Nhân',
            'customer_phone' => '0901234567',
        ]);

        $this->assertSame(BookingStatus::PendingPayment, $booking->status);
        $this->assertSame(520000, $booking->total_amount);
        $this->assertSame(156000, $booking->deposit_amount);
        $this->assertNotNull($booking->hold_expires_at);
        $this->assertTrue($booking->start_at_utc->equalTo($start));
        $this->assertTrue($booking->end_at_utc->equalTo($start->addMinutes(90)));
        $this->assertDatabaseHas('booking_status_logs', [
            'booking_id' => $booking->id,
            'from_status' => null,
            'to_status' => BookingStatus::PendingPayment->value,
        ]);
    }

    public function test_rejects_overlapping_unexpired_pending_booking(): void
    {
        $action = new CreateBookingAction();
        $start = CarbonImmutable::parse('2026-12-26 07:00:00', 'UTC');

        $action->execute([
            'service_id' => $this->fixedService->id,
            'staff_profile_id' => $this->staff->id,
            'start_at_utc' => $start,
            'customer_name' => 'Khách A',
            'customer_phone' => '0900000001',
        ]);

        $this->expectException(RuntimeException::class);

        $action->execute([
            'service_id' => $this->fixedService->id,
            'staff_profile_id' => $this->staff->id,
            'start_at_utc' => $start->addMinutes(60), // still inside 15m buffer_after
            'customer_name' => 'Khách B',
            'customer_phone' => '0900000002',
        ]);
    }

    public function test_allows_booking_after_buffer_and_after_expired_hold(): void
    {
        $action = new CreateBookingAction();
        $start = CarbonImmutable::parse('2026-12-26 07:00:00', 'UTC');

        $first = $action->execute([
            'service_id' => $this->fixedService->id,
            'staff_profile_id' => $this->staff->id,
            'start_at_utc' => $start,
            'customer_name' => 'Khách A',
            'customer_phone' => '0900000001',
        ]);

        // Back-to-back exactly at end of 60m + 15m buffer should succeed.
        $second = $action->execute([
            'service_id' => $this->fixedService->id,
            'staff_profile_id' => $this->staff->id,
            'start_at_utc' => $start->addMinutes(75),
            'customer_name' => 'Khách B',
            'customer_phone' => '0900000002',
        ]);

        $this->assertNotSame($first->id, $second->id);

        // Expire first hold, then allow re-booking the exact same slot.
        $first->update(['hold_expires_at' => CarbonImmutable::now('UTC')->subMinute()]);

        $third = $action->execute([
            'service_id' => $this->fixedService->id,
            'staff_profile_id' => $this->staff->id,
            'start_at_utc' => $start,
            'customer_name' => 'Khách C',
            'customer_phone' => '0900000003',
        ]);

        $this->assertSame(BookingStatus::PendingPayment, $third->status);
    }
}
