<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Service;
use App\Models\StaffProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function createBooking(array $overrides = []): Booking
    {
        $service = Service::query()->firstOrFail();
        $staff = StaffProfile::query()->orderBy('id')->firstOrFail();

        return Booking::query()->create(array_merge([
            'business_id' => $service->business_id,
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'booking_code' => 'BK-ADM-' . random_int(1000, 9999),
            'customer_name' => 'Khách Admin Test',
            'customer_phone' => '0901234567',
            'customer_email' => 'khach@yahoo.com',
            'start_at_utc' => CarbonImmutable::now('UTC'),
            'end_at_utc' => CarbonImmutable::now('UTC')->addMinutes(75),
            'status' => BookingStatus::Confirmed,
            'hold_expires_at' => null,
            'total_amount' => 350000,
            'deposit_amount' => 100000,
        ], $overrides));
    }

    public function test_guest_is_redirected_to_login_from_admin(): void
    {
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_customer_role_is_forbidden_from_admin(): void
    {
        $customer = User::factory()->create(['role' => UserRole::Customer]);

        $this->actingAs($customer)
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_owner_and_staff_can_access_admin_dashboard(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        $staff = User::factory()->create(['role' => UserRole::Staff]);

        $this->actingAs($owner)
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Dashboard'));

        $this->actingAs($staff)
            ->get('/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Dashboard'));
    }

    public function test_dashboard_stats_match_payments_ledger_and_filters(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        $tz = 'Asia/Ho_Chi_Minh';
        $todayLocal = CarbonImmutable::now($tz)->startOfDay();
        $todayDate = $todayLocal->toDateString();

        $confirmed = $this->createBooking([
            'booking_code' => 'BK-CONF-01',
            'customer_phone' => '0901111111',
            'start_at_utc' => $todayLocal->addHours(9)->utc(),
            'end_at_utc' => $todayLocal->addHours(10)->utc(),
            'status' => BookingStatus::Confirmed,
        ]);

        Payment::query()->create([
            'booking_id' => $confirmed->id,
            'type' => PaymentType::Deposit,
            'status' => PaymentStatus::Succeeded,
            'amount' => 100000,
            'provider' => 'mock',
            'idempotency_key' => 'adm-dep-1',
            'paid_at_utc' => $todayLocal->addHours(8)->utc(),
        ]);

        $cancelled = $this->createBooking([
            'booking_code' => 'BK-CANC-01',
            'customer_phone' => '0902222222',
            'start_at_utc' => $todayLocal->addHours(11)->utc(),
            'end_at_utc' => $todayLocal->addHours(12)->utc(),
            'status' => BookingStatus::Cancelled,
        ]);

        Payment::query()->create([
            'booking_id' => $cancelled->id,
            'type' => PaymentType::Deposit,
            'status' => PaymentStatus::Succeeded,
            'amount' => 100000,
            'provider' => 'mock',
            'idempotency_key' => 'adm-dep-2',
            'paid_at_utc' => $todayLocal->addHours(8)->utc(),
        ]);
        Payment::query()->create([
            'booking_id' => $cancelled->id,
            'type' => PaymentType::Refund,
            'status' => PaymentStatus::Succeeded,
            'amount' => 50000,
            'provider' => 'mock',
            'idempotency_key' => 'adm-ref-2',
            'paid_at_utc' => $todayLocal->addHours(9)->utc(),
        ]);

        $pending = $this->createBooking([
            'booking_code' => 'BK-PEND-01',
            'customer_phone' => '0903333333',
            'start_at_utc' => $todayLocal->addHours(14)->utc(),
            'end_at_utc' => $todayLocal->addHours(15)->utc(),
            'status' => BookingStatus::PendingPayment,
        ]);

        // Outside selected date range -> must be excluded.
        $this->createBooking([
            'booking_code' => 'BK-OLD-99',
            'start_at_utc' => $todayLocal->subDays(20)->utc(),
            'end_at_utc' => $todayLocal->subDays(20)->addHour()->utc(),
            'status' => BookingStatus::Confirmed,
        ]);

        $this->actingAs($owner)
            ->get("/admin?from={$todayDate}&to={$todayDate}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Dashboard')
                ->where('stats.total', 3)
                ->where('stats.confirmed', 1)
                ->where('stats.pending_payment', 1)
                ->where('stats.cancelled', 1)
                ->where('stats.gross_deposit', 200000)
                ->where('stats.refunded', 50000)
                ->where('stats.net_deposit', 150000)
                ->has('bookings.data', 3)
            );

        // Filter by status=confirmed
        $this->actingAs($owner)
            ->get("/admin?from={$todayDate}&to={$todayDate}&status=confirmed")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('bookings.data', 1)
                ->where('bookings.data.0.booking_code', 'BK-CONF-01')
            );

        // Search by phone
        $this->actingAs($owner)
            ->get("/admin?from={$todayDate}&to={$todayDate}&q=0903333333")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('bookings.data', 1)
                ->where('bookings.data.0.booking_code', $pending->booking_code)
            );
    }

    public function test_login_authenticates_owner_and_redirects_to_admin(): void
    {
        $owner = User::factory()->create([
            'email' => 'owner@mocnhienspa.test',
            'role' => UserRole::Owner,
        ]);

        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertRedirect('/admin');

        $this->assertAuthenticatedAs($owner);
    }
}
