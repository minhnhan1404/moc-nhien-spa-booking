<?php

namespace Tests\Feature;

use App\Actions\Booking\CancelBookingAction;
use App\Actions\Booking\CreateBookingAction;
use App\Actions\Booking\ExpireStaleBookingsAction;
use App\Actions\Loyalty\AwardLoyaltyPointsAction;
use App\Enums\BookingStatus;
use App\Enums\MembershipTier;
use App\Enums\UserRole;
use App\Enums\VoucherDiscountType;
use App\Enums\VoucherRedemptionStatus;
use App\Models\Booking;
use App\Models\LoyaltyPointLog;
use App\Models\Service;
use App\Models\StaffProfile;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class VoucherAndLoyaltyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function createBookingPayload(array $overrides = []): array
    {
        $service = Service::query()->orderBy('id')->firstOrFail();
        $staff = StaffProfile::query()->orderBy('id')->firstOrFail();

        return array_merge([
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => CarbonImmutable::now('UTC')->addDays(2)->setTime(7, 0)->toIso8601String(),
            'customer_name' => 'Khách Voucher',
            'customer_phone' => '0901234567',
            'customer_email' => 'voucher@yahoo.com',
        ], $overrides);
    }

    public function test_guest_can_apply_chao10_voucher_and_tampered_amounts_are_ignored(): void
    {
        $service = Service::query()->orderBy('id')->firstOrFail(); // 350.000đ, cọc 100.000đ

        $this->post('/bookings', $this->createBookingPayload([
            'voucher_code' => '  chao10 ',
            'discount_amount' => 999999,
            'total_amount' => 1,
            'deposit_amount' => 1,
        ]))->assertRedirect();

        $booking = Booking::query()->firstOrFail();
        $this->assertSame($service->price, $booking->subtotal_amount);
        $this->assertSame(35000, $booking->discount_amount); // 10% of 350.000đ
        $this->assertSame(315000, $booking->total_amount);
        $this->assertSame(100000, $booking->deposit_amount);
        $this->assertSame('CHAO10', $booking->voucher_code);

        $this->assertDatabaseHas('voucher_redemptions', [
            'booking_id' => $booking->id,
            'discount_amount' => 35000,
            'status' => VoucherRedemptionStatus::Reserved->value,
            'customer_phone_normalized' => '0901234567',
        ]);
    }

    public function test_voucher_preview_does_not_create_redemption(): void
    {
        $response = $this->postJson('/vouchers/preview', [
            'code' => 'chao10',
            'service_id' => Service::query()->orderBy('id')->firstOrFail()->id,
            'customer_phone' => '+84 901 234 567',
        ]);

        $response->assertOk()
            ->assertJson([
                'valid' => true,
                'code' => 'CHAO10',
                'discount_amount' => 35000,
                'total_amount' => 315000,
            ]);

        $this->assertSame(0, VoucherRedemption::query()->count());
    }

    public function test_voucher_rejects_expired_inactive_min_order_usage_and_per_user_limits(): void
    {
        $service = Service::query()->orderBy('id')->firstOrFail(); // 350.000đ
        $staff = StaffProfile::query()->orderBy('id')->firstOrFail();
        $baseStart = CarbonImmutable::now('UTC')->addDays(2)->setTime(2, 0);

        Voucher::query()->create([
            'business_id' => $service->business_id,
            'code' => 'EXPIRED10',
            'name' => 'Hết hạn',
            'discount_type' => VoucherDiscountType::Fixed,
            'discount_value' => 10000,
            'expires_at_utc' => CarbonImmutable::now('UTC')->subMinute(),
            'is_active' => true,
        ]);

        Voucher::query()->create([
            'business_id' => $service->business_id,
            'code' => 'OFF10',
            'name' => 'Đã tắt',
            'discount_type' => VoucherDiscountType::Fixed,
            'discount_value' => 10000,
            'is_active' => false,
        ]);

        Voucher::query()->create([
            'business_id' => $service->business_id,
            'code' => 'FUTURE10',
            'name' => 'Chưa mở',
            'discount_type' => VoucherDiscountType::Fixed,
            'discount_value' => 10000,
            'starts_at_utc' => CarbonImmutable::now('UTC')->addDay(),
            'is_active' => true,
        ]);

        Voucher::query()->create([
            'business_id' => $service->business_id,
            'code' => 'BIGONLY',
            'name' => 'Đơn lớn',
            'discount_type' => VoucherDiscountType::Fixed,
            'discount_value' => 50000,
            'min_order_amount' => 900000,
            'is_active' => true,
        ]);

        foreach (['EXPIRED10', 'OFF10', 'FUTURE10', 'BIGONLY'] as $code) {
            $this->post('/bookings', $this->createBookingPayload([
                'voucher_code' => $code,
                'start_at_utc' => $baseStart->toIso8601String(),
            ]))->assertSessionHasErrors('voucher_code');
        }

        // Test per_user_limit with +84 <-> 0 normalization on CHAO10
        $this->post('/bookings', $this->createBookingPayload([
            'voucher_code' => 'CHAO10',
            'customer_phone' => '0901234567',
            'start_at_utc' => $baseStart->toIso8601String(),
        ]))->assertRedirect();

        $this->post('/bookings', $this->createBookingPayload([
            'voucher_code' => 'CHAO10',
            'customer_phone' => '+84 901 234 567',
            'start_at_utc' => $baseStart->addHours(3)->toIso8601String(),
        ]))->assertSessionHasErrors('voucher_code');

        // Test global usage_limit = 1
        Voucher::query()->create([
            'business_id' => $service->business_id,
            'code' => 'ONEONLY',
            'name' => 'Chỉ 1 lượt',
            'discount_type' => VoucherDiscountType::Fixed,
            'discount_value' => 20000,
            'usage_limit' => 1,
            'per_user_limit' => 1,
            'is_active' => true,
        ]);

        $this->post('/bookings', $this->createBookingPayload([
            'voucher_code' => 'ONEONLY',
            'customer_phone' => '0902222222',
            'start_at_utc' => $baseStart->addHours(6)->toIso8601String(),
        ]))->assertRedirect();

        $this->post('/bookings', $this->createBookingPayload([
            'voucher_code' => 'ONEONLY',
            'customer_phone' => '0903333333',
            'start_at_utc' => $baseStart->addHours(9)->toIso8601String(),
        ]))->assertSessionHasErrors('voucher_code');
    }

    public function test_min_tier_voucher_restricts_guests_and_lower_tiers(): void
    {
        $service = Service::query()->orderBy('price', 'desc')->firstOrFail(); // 780.000đ (>= 500k)
        $baseStart = CarbonImmutable::now('UTC')->addDays(3)->setTime(2, 0);

        // Guest blocked on VIP100 (min_tier=silver)
        $this->post('/bookings', $this->createBookingPayload([
            'service_id' => $service->id,
            'voucher_code' => 'VIP100',
            'start_at_utc' => $baseStart->toIso8601String(),
        ]))->assertSessionHasErrors('voucher_code');

        // Member blocked on VIP100
        $member = User::factory()->create(['role' => UserRole::Customer]);
        $this->actingAs($member)->post('/bookings', $this->createBookingPayload([
            'service_id' => $service->id,
            'voucher_code' => 'VIP100',
            'start_at_utc' => $baseStart->toIso8601String(),
        ]))->assertSessionHasErrors('voucher_code');

        // Silver allowed on VIP100
        $silver = User::factory()->create(['role' => UserRole::Customer]);
        $silver->membership_tier = MembershipTier::Silver;
        $silver->save();

        $this->actingAs($silver)->post('/bookings', $this->createBookingPayload([
            'service_id' => $service->id,
            'voucher_code' => 'VIP100',
            'start_at_utc' => $baseStart->toIso8601String(),
        ]))->assertRedirect();

        $booking = Booking::query()->firstOrFail();
        $this->assertSame(100000, $booking->discount_amount);
        $this->assertSame($service->price - 100000, $booking->total_amount);
    }

    public function test_cancel_and_expire_release_voucher_for_reuse(): void
    {
        $service = Service::query()->orderBy('id')->firstOrFail();
        $staff = StaffProfile::query()->orderBy('id')->firstOrFail();
        Voucher::query()->create([
            'business_id' => $service->business_id,
            'code' => 'REUSE1',
            'name' => 'Dùng lại',
            'discount_type' => VoucherDiscountType::Fixed,
            'discount_value' => 30000,
            'usage_limit' => 1,
            'is_active' => true,
        ]);

        $start1 = CarbonImmutable::now('UTC')->addDays(2)->setTime(2, 0);
        $start2 = CarbonImmutable::now('UTC')->addDays(2)->setTime(5, 0);

        $first = app(CreateBookingAction::class)->execute([
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => $start1,
            'customer_name' => 'A',
            'customer_phone' => '0901111111',
            'voucher_code' => 'REUSE1',
        ]);

        app(CancelBookingAction::class)->execute($first->booking_code, 'Hủy');
        $this->assertSame(
            VoucherRedemptionStatus::Released,
            VoucherRedemption::query()->where('booking_id', $first->id)->firstOrFail()->status
        );

        // Reuse succeeds and then expires
        $second = app(CreateBookingAction::class)->execute([
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => $start2,
            'customer_name' => 'B',
            'customer_phone' => '0902222222',
            'voucher_code' => 'REUSE1',
        ]);
        $second->update(['hold_expires_at' => CarbonImmutable::now('UTC')->subMinute()]);
        app(ExpireStaleBookingsAction::class)->execute();

        $this->assertSame(
            VoucherRedemptionStatus::Released,
            VoucherRedemption::query()->where('booking_id', $second->id)->firstOrFail()->status
        );
    }

    public function test_100_percent_discount_auto_confirms_without_negative_amount(): void
    {
        $service = Service::query()->orderBy('id')->firstOrFail();
        Voucher::query()->create([
            'business_id' => $service->business_id,
            'code' => 'FREE100',
            'name' => 'Miễn phí 100%',
            'discount_type' => VoucherDiscountType::Percent,
            'discount_value' => 100,
            'is_active' => true,
        ]);

        $this->post('/bookings', $this->createBookingPayload([
            'voucher_code' => 'FREE100',
        ]))->assertRedirect();

        $booking = Booking::query()->firstOrFail();
        $this->assertSame($service->price, $booking->discount_amount);
        $this->assertSame(0, $booking->total_amount);
        $this->assertSame(0, $booking->deposit_amount);
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertSame(
            VoucherRedemptionStatus::Confirmed,
            VoucherRedemption::query()->where('booking_id', $booking->id)->firstOrFail()->status
        );
    }

    public function test_award_loyalty_points_is_idempotent_and_upgrades_tier(): void
    {
        $user = User::factory()->create(['role' => UserRole::Customer]);
        $service = Service::query()->orderBy('id')->firstOrFail();
        $staff = StaffProfile::query()->orderBy('id')->firstOrFail();

        $booking = Booking::query()->create([
            'business_id' => $service->business_id,
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'user_id' => $user->id,
            'booking_code' => 'BK-LOYAL-01',
            'customer_name' => $user->name,
            'customer_phone' => '0901234567',
            'start_at_utc' => CarbonImmutable::now('UTC')->subDay(),
            'end_at_utc' => CarbonImmutable::now('UTC')->subDay()->addHour(),
            'status' => BookingStatus::Completed,
            'subtotal_amount' => 1200000,
            'discount_amount' => 50000,
            'total_amount' => 1150000, // intdiv(1150000, 10000) = 115 pts -> Silver (>= 100)
            'deposit_amount' => 100000,
        ]);

        $action = app(AwardLoyaltyPointsAction::class);
        $action->execute($booking->id);
        $action->execute($booking->id); // Duplicate call must be idempotent

        $fresh = $user->fresh();
        $this->assertSame(115, $fresh->loyalty_points);
        $this->assertSame(MembershipTier::Silver, $fresh->membership_tier);
        $this->assertSame(1, LoyaltyPointLog::query()->where('booking_id', $booking->id)->count());
    }
}
