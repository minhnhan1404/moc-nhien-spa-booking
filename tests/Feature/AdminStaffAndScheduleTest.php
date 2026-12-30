<?php

namespace Tests\Feature;

use App\Actions\Booking\CreateBookingAction;
use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Business;
use App\Models\BusinessHour;
use App\Models\Service;
use App\Models\StaffProfile;
use App\Models\StaffSchedule;
use App\Models\TimeOff;
use App\Models\User;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class AdminStaffAndScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_role_authorization_and_no_delete_route_for_staff(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        $staffUser = User::factory()->create(['role' => UserRole::Staff]);
        $customer = User::factory()->create(['role' => UserRole::Customer]);
        $profile = StaffProfile::query()->firstOrFail();

        $this->actingAs($customer)->get('/admin/staff')->assertForbidden();
        $this->actingAs($customer)->put('/admin/business-hours', ['hours' => []])->assertForbidden();
        $this->actingAs($customer)->post('/admin/time-offs', [])->assertForbidden();

        $this->actingAs($staffUser)->get('/admin/staff')->assertOk();
        $this->actingAs($staffUser)->post('/admin/staff', ['name' => 'Hack'])->assertForbidden();
        $this->actingAs($staffUser)->patch("/admin/staff/{$profile->id}/toggle")->assertForbidden();
        $this->actingAs($staffUser)->put("/admin/staff/{$profile->id}/schedules", ['schedules' => []])->assertForbidden();
        $this->actingAs($staffUser)->put('/admin/business-hours', ['hours' => []])->assertForbidden();
        $this->actingAs($staffUser)->post('/admin/time-offs', [])->assertForbidden();

        $response = $this->actingAs($owner)->delete("/admin/staff/{$profile->id}");
        $this->assertContains($response->getStatusCode(), [404, 405]);
    }

    public function test_owner_crud_staff_service_assignment_and_user_id_validation(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        $staffAccount = User::factory()->create(['role' => UserRole::Staff]);
        $customer = User::factory()->create(['role' => UserRole::Customer]);
        $services = Service::query()->orderBy('id')->get();

        // Reject customer user_id
        $this->actingAs($owner)->post('/admin/staff', [
            'name' => 'Lan Phương',
            'role_title' => 'KTV',
            'service_ids' => [$services[0]->id],
            'user_id' => $customer->id,
        ])->assertSessionHasErrors('user_id');

        // Create valid staff profile linked to staff user
        $this->actingAs($owner)->post('/admin/staff', [
            'name' => 'Lan Phương',
            'role_title' => 'Chuyên viên',
            'phone' => '0909888777',
            'bio' => 'Chuyên trị liệu thảo mộc',
            'service_ids' => [$services[0]->id],
            'user_id' => $staffAccount->id,
        ])->assertRedirect();

        $created = StaffProfile::query()->where('name', 'Lan Phương')->firstOrFail();
        $this->assertSame('LP', $created->initials);
        $this->assertSame([$services[0]->id], $created->services()->pluck('services.id')->all());
        $this->assertSame(7, $created->schedules()->count());

        // Reject duplicate user_id on another staff
        $this->actingAs($owner)->post('/admin/staff', [
            'name' => 'Người Khác',
            'role_title' => 'KTV',
            'user_id' => $staffAccount->id,
        ])->assertSessionHasErrors('user_id');
    }

    public function test_business_hours_staff_break_and_slot_interval_drive_availability(): void
    {
        $business = Business::query()->firstOrFail();
        $business->update(['slot_interval_minutes' => 60]);
        $service = Service::query()->firstOrFail();
        $staff = StaffProfile::query()->firstOrFail();
        $tz = 'Asia/Ho_Chi_Minh';

        $targetLocal = CarbonImmutable::now($tz)->addDays(2)->startOfDay();
        $dow = $targetLocal->dayOfWeek;

        BusinessHour::query()->where('business_id', $business->id)->where('day_of_week', $dow)->update([
            'is_open' => true,
            'open_time' => '09:00:00',
            'close_time' => '17:00:00',
        ]);
        StaffSchedule::query()->where('staff_profile_id', $staff->id)->where('day_of_week', $dow)->update([
            'is_working' => true,
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'break_start_time' => '12:00:00',
            'break_end_time' => '13:30:00',
        ]);

        $availability = app(AvailabilityService::class);
        $slots = $availability->getSlotsForDate($targetLocal->toDateString(), $tz, $service, $staff->id);
        $times = array_column($slots, 'time');

        $this->assertContains('09:00', $times);
        $this->assertNotContains('12:00', $times);
        $this->assertNotContains('13:00', $times);
        $this->assertContains('14:00', $times);

        // Close that weekday -> returns []
        BusinessHour::query()->where('business_id', $business->id)->where('day_of_week', $dow)->update([
            'is_open' => false,
        ]);
        $this->assertSame([], $availability->getSlotsForDate($targetLocal->toDateString(), $tz, $service, $staff->id));
    }

    public function test_time_offs_block_slots_warn_on_conflicts_and_restore_on_delete(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        $business = Business::query()->firstOrFail();
        $service = Service::query()->firstOrFail();
        $staff = StaffProfile::query()->firstOrFail();
        $tz = 'Asia/Ho_Chi_Minh';

        $targetLocal = CarbonImmutable::now($tz)->addDays(2)->startOfDay();
        $dateKey = $targetLocal->toDateString();

        // Pre-existing confirmed booking at 10:00 local
        $booking = Booking::query()->create([
            'business_id' => $business->id,
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'booking_code' => 'BK-CONF-OFF',
            'customer_name' => 'Khách Trùng',
            'customer_phone' => '0901234567',
            'start_at_utc' => $targetLocal->addHours(10)->utc(),
            'end_at_utc' => $targetLocal->addHours(11)->addMinutes(15)->utc(),
            'status' => BookingStatus::Confirmed,
            'total_amount' => 350000,
            'deposit_amount' => 100000,
        ]);

        // Add business-wide time off 09:00-12:00 local
        $this->actingAs($owner)->post('/admin/time-offs', [
            'staff_profile_id' => '',
            'start_at' => $targetLocal->addHours(9)->format('Y-m-d\TH:i'),
            'end_at' => $targetLocal->addHours(12)->format('Y-m-d\TH:i'),
            'reason' => 'Nghỉ lễ sáng',
        ])->assertRedirect()->assertSessionHas('warning');

        $timeOff = TimeOff::query()->firstOrFail();
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);

        $slots = app(AvailabilityService::class)->getSlotsForDate($dateKey, $tz, $service, $staff->id);
        $times = array_column($slots, 'time');
        $this->assertNotContains('10:00', $times);

        // Delete time off -> slot returns
        $this->actingAs($owner)->delete("/admin/time-offs/{$timeOff->id}")->assertRedirect();
        $restoredSlots = app(AvailabilityService::class)->getSlotsForDate($dateKey, $tz, $service, $staff->id);
        $this->assertContains('10:00', array_column($restoredSlots, 'time'));
    }

    public function test_create_booking_enforces_staff_service_and_max_bookings_per_slot(): void
    {
        $business = Business::query()->firstOrFail();
        $service = Service::query()->firstOrFail();
        $staff = StaffProfile::query()->firstOrFail();
        $tz = 'Asia/Ho_Chi_Minh';
        $startUtc = CarbonImmutable::now($tz)->addDays(2)->setTime(10, 0)->utc();

        // Detach service from staff -> CreateBookingAction must reject
        $staff->services()->detach($service->id);
        $rejected = false;
        try {
            (new CreateBookingAction())->execute([
                'service_id' => $service->id,
                'staff_profile_id' => $staff->id,
                'start_at_utc' => $startUtc,
                'customer_name' => 'A',
                'customer_phone' => '0901234567',
            ]);
        } catch (RuntimeException) {
            $rejected = true;
        }
        $this->assertTrue($rejected, 'Booking must be rejected when staff is not assigned to the service.');

        // Re-attach and allow max_bookings_per_staff_slot = 2
        $staff->services()->attach($service->id);
        $business->update(['max_bookings_per_staff_slot' => 2]);

        (new CreateBookingAction())->execute([
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => $startUtc,
            'customer_name' => 'Khách 1',
            'customer_phone' => '0901234561',
        ]);
        (new CreateBookingAction())->execute([
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => $startUtc,
            'customer_name' => 'Khách 2',
            'customer_phone' => '0901234562',
        ]);

        // 3rd booking must be rejected
        $this->expectException(RuntimeException::class);
        (new CreateBookingAction())->execute([
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => $startUtc,
            'customer_name' => 'Khách 3',
            'customer_phone' => '0901234563',
        ]);
    }

    public function test_public_home_does_not_leak_staff_phone_or_user_id(): void
    {
        $staffUser = User::factory()->create(['role' => UserRole::Staff]);
        $staff = StaffProfile::query()->firstOrFail();
        $staff->update([
            'phone' => '0909000111',
            'user_id' => $staffUser->id,
            'bio' => 'Kỹ thuật viên 5 năm kinh nghiệm',
        ]);

        $this->get('/')->assertOk()->assertInertia(function (Assert $page): void {
            $profiles = $page->toArray()['props']['staffProfiles'];
            $this->assertArrayNotHasKey('phone', $profiles[0]);
            $this->assertArrayNotHasKey('user_id', $profiles[0]);
            $this->assertArrayHasKey('service_ids', $profiles[0]);
        });
    }
}
