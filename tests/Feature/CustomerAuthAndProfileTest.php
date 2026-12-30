<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MembershipTier;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Service;
use App\Models\StaffProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerAuthAndProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_register_creates_customer_with_default_tier_and_logs_in(): void
    {
        $response = $this->post('/register', [
            'name' => 'Nguyễn Lan Anh',
            'email' => 'lananh@yahoo.com',
            'phone' => '090 123 4567',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ]);

        $response->assertRedirect('/verify-email');
        $user = User::query()->where('email', 'lananh@yahoo.com')->firstOrFail();
        $this->assertSame(UserRole::Customer, $user->role);
        $this->assertSame(0, $user->loyalty_points);
        $this->assertSame(MembershipTier::Member, $user->membership_tier);
        $this->assertSame('0901234567', $user->phone);
        $this->assertAuthenticatedAs($user);
    }

    public function test_register_ignores_tampered_role_points_and_tier(): void
    {
        $this->post('/register', [
            'name' => 'Kẻ Giả Mạo',
            'email' => 'attacker@example.com',
            'phone' => '+84 912 345 678',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
            'role' => 'owner',
            'loyalty_points' => 9999,
            'membership_tier' => 'vip',
        ])->assertRedirect('/verify-email');

        $user = User::query()->where('email', 'attacker@example.com')->firstOrFail();
        $this->assertSame(UserRole::Customer, $user->role);
        $this->assertSame(0, $user->loyalty_points);
        $this->assertSame(MembershipTier::Member, $user->membership_tier);
    }

    public function test_register_and_profile_validate_phone_email_and_block_privilege_escalation(): void
    {
        $existing = User::factory()->create([
            'email' => 'dup@example.com',
            'phone' => '0901112222',
            'role' => UserRole::Customer,
        ]);

        $this->post('/register', [
            'name' => 'Test Bad',
            'email' => 'dup@example.com',
            'phone' => 'abc',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ])->assertSessionHasErrors(['email', 'phone']);

        $user = User::factory()->create([
            'email' => 'me@example.com',
            'phone' => '0902223333',
            'role' => UserRole::Customer,
        ]);

        $this->actingAs($user)
            ->put('/profile', [
                'name' => 'Updated Name',
                'email' => $existing->email,
                'phone' => '12345',
                'role' => 'owner',
                'loyalty_points' => 5000,
                'membership_tier' => 'vip',
            ])
            ->assertSessionHasErrors(['email', 'phone']);

        $this->actingAs($user)
            ->put('/profile', [
                'name' => 'Tên Mới',
                'email' => 'me@example.com',
                'phone' => '090 999 8888',
                'role' => 'owner',
                'loyalty_points' => 5000,
                'membership_tier' => 'vip',
            ])
            ->assertRedirect();

        $fresh = $user->fresh();
        $this->assertSame('Tên Mới', $fresh->name);
        $this->assertSame('0909998888', $fresh->phone);
        $this->assertSame(UserRole::Customer, $fresh->role);
        $this->assertSame(0, $fresh->loyalty_points);
        $this->assertSame(MembershipTier::Member, $fresh->membership_tier);
    }

    public function test_change_password_requires_current_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('oldpassword'),
            'role' => UserRole::Customer,
        ]);

        $this->actingAs($user)
            ->put('/profile/password', [
                'current_password' => 'wrongpass',
                'password' => 'newpassword1',
                'password_confirmation' => 'newpassword1',
            ])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($user)
            ->put('/profile/password', [
                'current_password' => 'oldpassword',
                'password' => 'newpassword1',
                'password_confirmation' => 'newpassword1',
            ])
            ->assertRedirect();

        $this->assertTrue(Hash::check('newpassword1', $user->fresh()->password));
    }

    public function test_guests_are_redirected_from_profile_and_my_bookings(): void
    {
        $this->get('/profile')->assertRedirect('/login');
        $this->get('/my-bookings')->assertRedirect('/login');
    }

    public function test_guest_booking_keeps_user_id_null_and_customer_booking_links_user_id(): void
    {
        $service = Service::query()->firstOrFail();
        $staff = StaffProfile::query()->orderBy('id')->firstOrFail();
        $baseStart = CarbonImmutable::now('UTC')->addDays(2)->setTime(2, 0);

        $this->post('/bookings', [
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => $baseStart->toIso8601String(),
            'customer_name' => 'Khách Vãng Lai',
            'customer_phone' => '0901234567',
            'customer_email' => 'guest@yahoo.com',
        ])->assertRedirect();

        $guestBooking = Booking::query()->firstOrFail();
        $this->assertNull($guestBooking->user_id);

        $customer = User::factory()->create([
            'role' => UserRole::Customer,
            'email' => 'guest@yahoo.com',
            'phone' => '0901234567',
        ]);

        $this->actingAs($customer)
            ->post('/bookings', [
                'service_id' => $service->id,
                'staff_profile_id' => $staff->id,
                'start_at_utc' => $baseStart->addHours(3)->toIso8601String(),
                'customer_name' => 'Khách Thành Viên',
                'customer_phone' => '0901234567',
                'customer_email' => 'guest@yahoo.com',
            ])->assertRedirect();

        $ownBooking = Booking::query()->where('customer_name', 'Khách Thành Viên')->firstOrFail();
        $this->assertSame($customer->id, $ownBooking->user_id);

        // /my-bookings must only return bookings where user_id === auth()->id(), never guest bookings with same email/phone!
        $this->actingAs($customer)
            ->get('/my-bookings')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/MyBookings')
                ->has('bookings.data', 1)
                ->where('bookings.data.0.booking_code', $ownBooking->booking_code)
            );
    }

    public function test_login_redirects_owner_to_admin_and_customer_to_my_bookings(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        $customer = User::factory()->create(['role' => UserRole::Customer]);

        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertRedirect('/admin');

        $this->post('/logout')->assertRedirect('/');

        $this->post('/login', [
            'email' => $customer->email,
            'password' => 'password',
        ])->assertRedirect('/my-bookings');
    }
}
