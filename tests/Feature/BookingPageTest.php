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

        $tomorrow = CarbonImmutable::now('Asia/Ho_Chi_Minh')->addDay()->toDateString();

        $this->get("/?date={$tomorrow}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Booking/Home')
                ->where('business.name', 'Mộc Nhiên Spa')
                ->has('services', 3)
                ->has('staffProfiles', 2)
                ->has('dates', 14)
                ->where('slots', fn ($slots) => count($slots) > 0)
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

    public function test_invalid_customer_phone_values_are_rejected(): void
    {
        $this->seed();
        $service = Service::query()->firstOrFail();
        $staff = StaffProfile::query()->firstOrFail();
        $baseStart = CarbonImmutable::now('UTC')->addDay()->setTime(7, 0, 0);

        $invalidPhones = [
            'a',
            '12345',
            '090123456a',
            '   ',
            '0000000000',
            str_repeat('9', 33),
            ['0901234567'],
        ];

        foreach ($invalidPhones as $i => $phone) {
            $response = $this->post('/bookings', [
                'service_id' => $service->id,
                'staff_profile_id' => $staff->id,
                'start_at_utc' => $baseStart->addHours($i)->toIso8601String(),
                'customer_name' => 'Khách Lỗi',
                'customer_phone' => $phone,
            ]);

            $response->assertSessionHasErrors('customer_phone');
        }

        $this->assertSame(0, Booking::query()->count());
    }

    public function test_valid_customer_phone_formats_are_accepted(): void
    {
        $this->seed();
        $service = Service::query()->firstOrFail();
        $staff = StaffProfile::query()->firstOrFail();
        $baseStart = CarbonImmutable::now('UTC')->addDays(2)->setTime(2, 0, 0);

        $validPhones = [
            '0901234567',
            '090 123 4567',
            '+84 901 234 567',
            '02838221234',
        ];

        foreach ($validPhones as $i => $phone) {
            $response = $this->post('/bookings', [
                'service_id' => $service->id,
                'staff_profile_id' => $staff->id,
                'start_at_utc' => $baseStart->addHours($i * 2)->toIso8601String(),
                'customer_name' => "Khách {$i}",
                'customer_phone' => $phone,
            ]);

            $response->assertSessionDoesntHaveErrors('customer_phone');
            $response->assertRedirect();
        }

        $this->assertSame(count($validPhones), Booking::query()->count());
    }

    public function test_customer_email_accepts_non_gmail_and_nullable_but_rejects_invalid(): void
    {
        $this->seed();
        $service = Service::query()->firstOrFail();
        $staff = StaffProfile::query()->firstOrFail();
        $baseStart = CarbonImmutable::now('UTC')->addDays(3)->setTime(1, 0, 0);

        foreach (['khach@yahoo.com', 'khach@congty.vn', '', null] as $i => $email) {
            $response = $this->post('/bookings', [
                'service_id' => $service->id,
                'staff_profile_id' => $staff->id,
                'start_at_utc' => $baseStart->addHours($i * 2)->toIso8601String(),
                'customer_name' => "Khách Email {$i}",
                'customer_phone' => '0901234567',
                'customer_email' => $email,
            ]);

            $response->assertSessionDoesntHaveErrors('customer_email');
            $response->assertRedirect();
        }

        foreach (['khong-phai-email', 'a@b'] as $i => $email) {
            $response = $this->post('/bookings', [
                'service_id' => $service->id,
                'staff_profile_id' => $staff->id,
                'start_at_utc' => $baseStart->addDays(1)->addHours($i * 2)->toIso8601String(),
                'customer_name' => "Khách Email Lỗi {$i}",
                'customer_phone' => '0901234567',
                'customer_email' => $email,
            ]);

            $response->assertSessionHasErrors('customer_email');
        }
    }
}
