<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Service;
use App\Models\StaffProfile;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BookingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_renders_real_props_and_persists_booking(): void
    {
        $this->seed();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Booking/Home')
                ->where('business.name', 'Mộc Nhiên Spa')
                ->has('services', 3)
                ->has('staffProfiles', 2)
                ->has('dates', 7)
                ->has('slots', 10)
            );

        $service = Service::query()->firstOrFail();
        $staff = StaffProfile::query()->firstOrFail();
        $startAtUtc = CarbonImmutable::now('UTC')->addDay()->setTime(7, 0, 0)->toIso8601String();

        $post = $this->post('/bookings', [
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => $startAtUtc,
            'customer_name' => 'Nguyễn Minh Anh',
            'customer_phone' => '0901234567',
            'customer_email' => 'minhanh@example.com',
        ]);

        $post->assertRedirect();
        $post->assertSessionHas('booking.status', 'pending_payment');
        $this->assertDatabaseHas('bookings', [
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'customer_name' => 'Nguyễn Minh Anh',
            'customer_phone' => '0901234567',
            'total_amount' => $service->price,
            'deposit_amount' => $service->computeDepositAmount(),
        ]);

        // Duplicate slot must return validation error and keep only 1 booking row.
        $dup = $this->post('/bookings', [
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => $startAtUtc,
            'customer_name' => 'Khách Trùng',
            'customer_phone' => '0909999999',
        ]);

        $dup->assertSessionHasErrors('start_at_utc');
        $this->assertSame(1, Booking::query()->count());
    }
}
