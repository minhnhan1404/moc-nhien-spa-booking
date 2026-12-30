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

    public function test_dashboard_revenue_series_top_services_and_recent_activities(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        $customer = User::factory()->create(['role' => UserRole::Customer]);
        $tz = 'Asia/Ho_Chi_Minh';
        $todayLocal = CarbonImmutable::now($tz)->startOfDay();
        $todayKey = $todayLocal->toDateString();
        $yesterdayKey = $todayLocal->subDay()->toDateString();

        $services = Service::query()->orderBy('id')->get();
        $bookingToday = $this->createBooking([
            'booking_code' => 'BK-SER-01',
            'service_id' => $services[0]->id,
            'start_at_utc' => $todayLocal->addHours(10)->utc(),
            'end_at_utc' => $todayLocal->addHours(11)->utc(),
            'status' => BookingStatus::Confirmed,
        ]);
        $bookingYesterday = $this->createBooking([
            'booking_code' => 'BK-SER-02',
            'service_id' => $services[1]->id,
            'start_at_utc' => $todayLocal->subDay()->addHours(10)->utc(),
            'end_at_utc' => $todayLocal->subDay()->addHours(11)->utc(),
            'status' => BookingStatus::Completed,
        ]);

        // Succeeded deposit & refund today -> net 70000
        Payment::query()->create([
            'booking_id' => $bookingToday->id,
            'type' => PaymentType::Deposit,
            'status' => PaymentStatus::Succeeded,
            'amount' => 100000,
            'provider' => 'mock',
            'idempotency_key' => 'ser-dep-today',
            'paid_at_utc' => $todayLocal->addHours(9)->utc(),
        ]);
        Payment::query()->create([
            'booking_id' => $bookingToday->id,
            'type' => PaymentType::Refund,
            'status' => PaymentStatus::Succeeded,
            'amount' => 30000,
            'provider' => 'mock',
            'idempotency_key' => 'ser-ref-today',
            'paid_at_utc' => $todayLocal->addHours(10)->utc(),
        ]);
        // Failed payment must be ignored
        Payment::query()->create([
            'booking_id' => $bookingToday->id,
            'type' => PaymentType::Deposit,
            'status' => PaymentStatus::Failed,
            'amount' => 500000,
            'provider' => 'mock',
            'idempotency_key' => 'ser-fail-today',
            'paid_at_utc' => $todayLocal->addHours(10)->utc(),
        ]);
        // Deposit yesterday -> 50000
        Payment::query()->create([
            'booking_id' => $bookingYesterday->id,
            'type' => PaymentType::Deposit,
            'status' => PaymentStatus::Succeeded,
            'amount' => 50000,
            'provider' => 'mock',
            'idempotency_key' => 'ser-dep-yest',
            'paid_at_utc' => $todayLocal->subDay()->addHours(9)->utc(),
        ]);

        for ($i = 0; $i < 8; $i++) {
            $bookingToday->statusLogs()->create([
                'from_status' => BookingStatus::PendingPayment->value,
                'to_status' => BookingStatus::Confirmed->value,
                'reason' => "Sự kiện test {$i}",
            ]);
        }

        $this->actingAs($owner)
            ->get('/admin?range=7d')
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($todayKey, $yesterdayKey, $customer): void {
                $page->where('range', '7d')
                    ->has('revenueSeries', 7)
                    ->has('topServices', 2)
                    ->has('recentActivities', 6)
                    ->where('kpiComparison.bookings_today', 1)
                    ->where('kpiComparison.bookings_delta', 0)
                    ->where('kpiComparison.customers_total', 1)
                    ->where('kpiComparison.staff_active_count', 2);

                $props = $page->toArray()['props'];
                $seriesByDate = collect($props['revenueSeries'])->keyBy('date');
                $this->assertSame(70000, $seriesByDate[$todayKey]['amount']);
                $this->assertSame(50000, $seriesByDate[$yesterdayKey]['amount']);

                $firstActivity = $props['recentActivities'][0];
                $this->assertArrayNotHasKey('customer_phone', $firstActivity);
                $this->assertArrayNotHasKey('customer_email', $firstActivity);
                $this->assertNotNull($customer->id);
            });

        $this->actingAs($owner)
            ->get('/admin?range=30d')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('range', '30d')
                ->has('revenueSeries', 30)
            );
    }

    public function test_dashboard_top_services_returns_empty_array_when_no_bookings(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);

        $this->actingAs($owner)
            ->get('/admin?range=7d')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('topServices', [])
                ->has('revenueSeries', 7)
                ->where('recentActivities', [])
            );
    }
}
