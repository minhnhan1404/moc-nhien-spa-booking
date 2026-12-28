<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MembershipTier;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\UserRole;
use App\Enums\VoucherDiscountType;
use App\Enums\VoucherRedemptionStatus;
use App\Models\Booking;
use App\Models\LoyaltyPointLog;
use App\Models\Payment;
use App\Models\Service;
use App\Models\StaffProfile;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminVoucherAndCustomerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $staff;
    private User $customer;
    private Service $service;
    private StaffProfile $staffProfile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->owner = User::factory()->create(['role' => UserRole::Owner]);
        $this->staff = User::factory()->create(['role' => UserRole::Staff]);
        $this->customer = User::factory()->create([
            'name' => 'Nguyễn Lan Anh',
            'email' => 'lananh@yahoo.com',
            'phone' => '0901234567',
            'role' => UserRole::Customer,
        ]);

        $this->service = Service::query()->orderBy('id')->firstOrFail();
        $this->staffProfile = StaffProfile::query()->orderBy('id')->firstOrFail();
    }

    private function createBooking(array $overrides = []): Booking
    {
        return Booking::query()->create(array_merge([
            'business_id' => $this->service->business_id,
            'service_id' => $this->service->id,
            'staff_profile_id' => $this->staffProfile->id,
            'user_id' => $this->customer->id,
            'booking_code' => 'BK-P73-' . random_int(1000, 9999),
            'customer_name' => $this->customer->name,
            'customer_phone' => $this->customer->phone,
            'customer_email' => $this->customer->email,
            'start_at_utc' => CarbonImmutable::now('UTC')->addHour(),
            'end_at_utc' => CarbonImmutable::now('UTC')->addHours(2),
            'status' => BookingStatus::Confirmed,
            'subtotal_amount' => 1100000,
            'discount_amount' => 0,
            'total_amount' => 1100000,
            'deposit_amount' => 100000,
        ], $overrides));
    }

    public function test_guests_are_redirected_to_login_from_new_admin_routes(): void
    {
        $booking = $this->createBooking();

        $this->get('/admin/vouchers')->assertRedirect('/login');
        $this->get('/admin/customers')->assertRedirect('/login');
        $this->post("/admin/bookings/{$booking->booking_code}/complete")->assertRedirect('/login');
        $this->post("/admin/bookings/{$booking->booking_code}/no-show")->assertRedirect('/login');
    }

    public function test_customer_role_is_forbidden_from_all_admin_operations(): void
    {
        $booking = $this->createBooking();

        $this->actingAs($this->customer)->get('/admin/vouchers')->assertForbidden();
        $this->actingAs($this->customer)->get('/admin/customers')->assertForbidden();
        $this->actingAs($this->customer)->post("/admin/bookings/{$booking->booking_code}/complete")->assertForbidden();
        $this->actingAs($this->customer)->post("/admin/bookings/{$booking->booking_code}/no-show")->assertForbidden();
    }

    public function test_staff_can_view_vouchers_and_customers_but_cannot_mutate_vouchers(): void
    {
        $voucher = Voucher::query()->where('code', 'CHAO10')->firstOrFail();

        $this->actingAs($this->staff)
            ->get('/admin/vouchers')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Vouchers/Index'));

        $this->actingAs($this->staff)
            ->get('/admin/customers')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Customers/Index'));

        $this->actingAs($this->staff)
            ->post('/admin/vouchers', [
                'code' => 'STAFFNO',
                'name' => 'Không được tạo',
                'discount_type' => 'fixed',
                'discount_value' => 10000,
                'min_order_amount' => 0,
            ])
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->put("/admin/vouchers/{$voucher->id}", [
                'code' => 'CHAO10',
                'name' => 'Sửa trái phép',
                'discount_type' => 'fixed',
                'discount_value' => 10000,
                'min_order_amount' => 0,
            ])
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->patch("/admin/vouchers/{$voucher->id}/toggle")
            ->assertForbidden();
    }

    public function test_owner_crud_voucher_converts_timezone_and_validates_strictly(): void
    {
        // Reject percent > 100, duplicate code case-insensitive, expires_at <= starts_at
        $this->actingAs($this->owner)->post('/admin/vouchers', [
            'code' => 'chao10',
            'name' => 'Trùng mã',
            'discount_type' => 'percent',
            'discount_value' => 120,
            'min_order_amount' => 0,
            'starts_at' => '2027-01-10T10:00',
            'expires_at' => '2027-01-10T09:00',
        ])->assertSessionHasErrors(['code', 'discount_value', 'expires_at']);

        // Valid create with GMT+7 -> UTC conversion (09:00 GMT+7 = 02:00 UTC)
        $this->actingAs($this->owner)->post('/admin/vouchers', [
            'code' => '  tet_2027  ',
            'name' => 'Ưu đãi Tết 2027',
            'description' => 'Giảm 20% tối đa 80k',
            'discount_type' => 'percent',
            'discount_value' => 20,
            'max_discount_amount' => 80000,
            'min_order_amount' => 300000,
            'usage_limit' => 50,
            'per_user_limit' => 1,
            'min_tier' => 'silver',
            'starts_at' => '2027-01-20T09:00',
            'expires_at' => '2027-02-01T21:00',
        ])->assertRedirect();

        $voucher = Voucher::query()->where('code', 'TET_2027')->firstOrFail();
        $this->assertSame(VoucherDiscountType::Percent, $voucher->discount_type);
        $this->assertSame(20, $voucher->discount_value);
        $this->assertSame('2027-01-20 02:00:00', $voucher->starts_at_utc->format('Y-m-d H:i:s'));
        $this->assertSame('2027-02-01 14:00:00', $voucher->expires_at_utc->format('Y-m-d H:i:s'));
        $this->assertTrue($voucher->is_active);

        // Update voucher: switching to fixed clears max_discount_amount
        $this->actingAs($this->owner)->put("/admin/vouchers/{$voucher->id}", [
            'code' => 'TET_2027',
            'name' => 'Ưu đãi Tết (sửa)',
            'discount_type' => 'fixed',
            'discount_value' => 50000,
            'max_discount_amount' => 99999,
            'min_order_amount' => 200000,
            'usage_limit' => 100,
            'per_user_limit' => 2,
            'min_tier' => 'member',
        ])->assertRedirect();

        $voucher->refresh();
        $this->assertSame('Ưu đãi Tết (sửa)', $voucher->name);
        $this->assertSame(VoucherDiscountType::Fixed, $voucher->discount_type);
        $this->assertNull($voucher->max_discount_amount);

        // Toggle active off
        $this->actingAs($this->owner)->patch("/admin/vouchers/{$voucher->id}/toggle")->assertRedirect();
        $this->assertFalse($voucher->fresh()->is_active);
    }

    public function test_complete_booking_awards_points_upgrades_tier_and_blocks_duplicate(): void
    {
        $booking = $this->createBooking(['total_amount' => 1150000]); // 115 points -> Silver

        $this->actingAs($this->staff)
            ->post("/admin/bookings/{$booking->booking_code}/complete")
            ->assertRedirect();

        $this->assertSame(BookingStatus::Completed, $booking->fresh()->status);
        $this->assertDatabaseHas('booking_status_logs', [
            'booking_id' => $booking->id,
            'from_status' => BookingStatus::Confirmed->value,
            'to_status' => BookingStatus::Completed->value,
        ]);

        $freshCustomer = $this->customer->fresh();
        $this->assertSame(115, $freshCustomer->loyalty_points);
        $this->assertSame(MembershipTier::Silver, $freshCustomer->membership_tier);
        $this->assertSame(1, LoyaltyPointLog::query()->where('booking_id', $booking->id)->count());

        // Second attempt must be rejected and NOT award duplicate points
        $this->actingAs($this->owner)
            ->post("/admin/bookings/{$booking->booking_code}/complete")
            ->assertSessionHasErrors('booking');

        $this->assertSame(115, $this->customer->fresh()->loyalty_points);
        $this->assertSame(1, LoyaltyPointLog::query()->where('booking_id', $booking->id)->count());
    }

    public function test_mark_no_show_does_not_award_points_refund_or_release_voucher(): void
    {
        $voucher = Voucher::query()->where('code', 'CHAO10')->firstOrFail();
        $booking = $this->createBooking([
            'voucher_id' => $voucher->id,
            'voucher_code' => $voucher->code,
            'discount_amount' => 35000,
        ]);

        VoucherRedemption::query()->create([
            'business_id' => $booking->business_id,
            'voucher_id' => $voucher->id,
            'booking_id' => $booking->id,
            'user_id' => $this->customer->id,
            'customer_phone_normalized' => '0901234567',
            'discount_amount' => 35000,
            'status' => VoucherRedemptionStatus::Confirmed,
            'redeemed_at_utc' => CarbonImmutable::now('UTC'),
        ]);

        Payment::query()->create([
            'booking_id' => $booking->id,
            'type' => PaymentType::Deposit,
            'status' => PaymentStatus::Succeeded,
            'amount' => 100000,
            'provider' => 'mock',
            'idempotency_key' => 'noshow-dep-1',
            'paid_at_utc' => CarbonImmutable::now('UTC'),
        ]);

        $this->actingAs($this->staff)
            ->post("/admin/bookings/{$booking->booking_code}/no-show")
            ->assertRedirect();

        $this->assertSame(BookingStatus::NoShow, $booking->fresh()->status);
        $this->assertSame(0, $this->customer->fresh()->loyalty_points);
        $this->assertSame(0, Payment::query()->where('booking_id', $booking->id)->where('type', PaymentType::Refund->value)->count());
        $this->assertSame(
            VoucherRedemptionStatus::Confirmed,
            VoucherRedemption::query()->where('booking_id', $booking->id)->firstOrFail()->status
        );
    }

    public function test_complete_guest_and_zero_total_bookings_succeed_without_point_logs(): void
    {
        $guestBooking = $this->createBooking(['user_id' => null]);
        $freeBooking = $this->createBooking(['total_amount' => 0, 'deposit_amount' => 0]);

        $this->actingAs($this->staff)
            ->post("/admin/bookings/{$guestBooking->booking_code}/complete")
            ->assertRedirect();
        $this->assertSame(BookingStatus::Completed, $guestBooking->fresh()->status);

        $this->actingAs($this->staff)
            ->post("/admin/bookings/{$freeBooking->booking_code}/complete")
            ->assertRedirect();
        $this->assertSame(BookingStatus::Completed, $freeBooking->fresh()->status);

        $this->assertSame(0, LoyaltyPointLog::query()->count());
    }

    public function test_admin_customers_lists_only_customers_and_supports_search_and_tier_filter(): void
    {
        $silverCustomer = User::factory()->create([
            'name' => 'Trần Bạc',
            'email' => 'tranbac@example.com',
            'phone' => '0987654321',
            'role' => UserRole::Customer,
        ]);
        $silverCustomer->membership_tier = MembershipTier::Silver;
        $silverCustomer->loyalty_points = 150;
        $silverCustomer->save();

        // Unfiltered list shows only customers (not owner/staff)
        $this->actingAs($this->owner)
            ->get('/admin/customers')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Customers/Index')
                ->has('customers.data', 2)
            );

        // Filter by tier=silver
        $this->actingAs($this->owner)
            ->get('/admin/customers?tier=silver')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('customers.data', 1)
                ->where('customers.data.0.email', 'tranbac@example.com')
            );

        // Search by phone
        $this->actingAs($this->owner)
            ->get('/admin/customers?q=0901234567')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('customers.data', 1)
                ->where('customers.data.0.email', 'lananh@yahoo.com')
            );
    }
}
