<?php

namespace Tests\Feature;

use App\Actions\Admin\AdminRescheduleBookingAction;
use App\Actions\Admin\RecordBalancePaymentAction;
use App\Actions\Booking\CancelBookingAction;
use App\Actions\Booking\CreateBookingAction;
use App\Actions\Booking\RescheduleBookingAction;
use App\Actions\Payment\PayBookingDepositAction;
use App\Actions\Payment\ProcessPaymentWebhookAction;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\UserRole;
use App\Models\AdminNotification;
use App\Models\Booking;
use App\Models\Business;
use App\Models\BusinessHour;
use App\Models\Payment;
use App\Models\Service;
use App\Models\StaffProfile;
use App\Models\StaffSchedule;
use App\Models\TimeOff;
use App\Models\User;
use App\Services\AdminNotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class AdminBookingOpsAndNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-30 03:00:00', 'UTC'));
        $this->seed();
        BusinessHour::query()->update(['is_open' => true, 'open_time' => '08:00:00', 'close_time' => '22:00:00']);
        StaffSchedule::query()->update(['is_working' => true, 'start_time' => '08:00:00', 'end_time' => '22:00:00', 'break_start_time' => null, 'break_end_time' => null]);
    }

    private function createBooking(array $overrides = [], bool $payDeposit = true): Booking
    {
        $service = Service::query()->orderBy('id')->firstOrFail();
        $staff = $overrides['staff'] ?? StaffProfile::query()->orderBy('id')->firstOrFail();
        $startUtc = $overrides['start_at_utc'] ?? CarbonImmutable::now('Asia/Ho_Chi_Minh')->addDays(2)->setTime(10, 0)->utc();

        $booking = (new CreateBookingAction())->execute([
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => $startUtc,
            'customer_name' => $overrides['customer_name'] ?? 'Khách Ops Test',
            'customer_phone' => $overrides['customer_phone'] ?? '0901234567',
            'customer_email' => $overrides['customer_email'] ?? 'ops@yahoo.com',
            'user_id' => $overrides['user_id'] ?? null,
        ]);

        if ($payDeposit) {
            app(PayBookingDepositAction::class)->execute($booking->booking_code, 'pay-' . $booking->booking_code);
            $booking->refresh();
        }

        return $booking;
    }

    public function test_role_authorization_for_admin_bookings_and_notifications(): void
    {
        $customer = User::factory()->create(['role' => UserRole::Customer, 'email_verified_at' => now()]);
        $staff = User::factory()->create(['role' => UserRole::Staff, 'email_verified_at' => now()]);
        $booking = $this->createBooking();
        $notif = AdminNotification::query()->create([
            'business_id' => $booking->business_id,
            'type' => 'booking_confirmed',
            'title' => 'Test',
            'body' => 'Test body',
            'target_url' => '/admin/bookings',
            'dedupe_key' => 'test-auth-notif-1',
        ]);

        $this->actingAs($customer)->get('/admin/bookings')->assertForbidden();
        $this->actingAs($customer)->get('/admin/notifications')->assertForbidden();
        $this->actingAs($customer)->patch("/admin/notifications/{$notif->id}/read")->assertForbidden();

        // Staff can view GET and mark notifications read
        $this->actingAs($staff)->get('/admin/bookings')->assertOk();
        $this->actingAs($staff)->get('/admin/notifications')->assertOk();
        $this->actingAs($staff)->patch("/admin/notifications/{$notif->id}/read")->assertRedirect();

        // Staff forbidden on owner-only mutations
        $this->actingAs($staff)->patch("/admin/bookings/{$booking->id}/reschedule", [
            'staff_profile_id' => $booking->staff_profile_id,
            'start_at' => CarbonImmutable::now('Asia/Ho_Chi_Minh')->addDays(3)->setTime(10, 0)->format('Y-m-d\TH:i'),
        ])->assertForbidden();
        $this->actingAs($staff)->patch("/admin/bookings/{$booking->id}/internal-note", [
            'internal_note' => 'Staff try',
        ])->assertForbidden();
        $this->actingAs($staff)->post("/admin/bookings/{$booking->id}/payments/balance", [
            'method' => 'cash',
            'amount' => 10000,
            'idempotency_key' => 'staff-bal-1',
        ])->assertForbidden();
    }

    public function test_admin_reschedule_validations_and_self_overlap(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        $staffList = StaffProfile::query()->orderBy('id')->get();
        $staffA = $staffList[0];
        $staffB = $staffList[1];

        $booking = $this->createBooking(['staff' => $staffA]);
        $originalPrice = $booking->service_unit_price_snapshot;
        $originalDeposit = $booking->service_deposit_snapshot;

        // Moving 30 minutes later overlapping own old slot must succeed
        $nearSameStart = CarbonImmutable::instance($booking->start_at_utc)->addMinutes(30);
        $this->actingAs($owner)->patch("/admin/bookings/{$booking->id}/reschedule", [
            'staff_profile_id' => $staffB->id,
            'start_at' => $nearSameStart->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i'),
            'reason' => 'Khách xin dời trễ 30p',
        ])->assertRedirect();

        $booking->refresh();
        $this->assertSame($staffB->id, $booking->staff_profile_id);
        $this->assertTrue($booking->start_at_utc->equalTo($nearSameStart));
        $this->assertSame($originalPrice, $booking->service_unit_price_snapshot);
        $this->assertSame($originalDeposit, $booking->service_deposit_snapshot);

        // Reject when new staff does not offer service
        $staffA->services()->detach($booking->service_id);
        $this->actingAs($owner)->patch("/admin/bookings/{$booking->id}/reschedule", [
            'staff_profile_id' => $staffA->id,
            'start_at' => CarbonImmutable::now('Asia/Ho_Chi_Minh')->addDays(4)->setTime(10, 0)->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('reschedule');

        // Reject when overlapping time_off
        $offStart = CarbonImmutable::now('Asia/Ho_Chi_Minh')->addDays(5)->setTime(9, 0)->utc();
        TimeOff::query()->create([
            'business_id' => $booking->business_id,
            'staff_profile_id' => null,
            'start_at_utc' => $offStart,
            'end_at_utc' => $offStart->addHours(3),
            'reason' => 'Nghỉ lễ',
        ]);
        $this->actingAs($owner)->patch("/admin/bookings/{$booking->id}/reschedule", [
            'staff_profile_id' => $staffB->id,
            'start_at' => $offStart->addHour()->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('reschedule');

        // Reject on cancelled booking
        app(CancelBookingAction::class)->execute($booking->booking_code, 'Hủy test');
        $this->expectException(RuntimeException::class);
        app(AdminRescheduleBookingAction::class)->execute(
            $booking->id,
            $staffB->id,
            CarbonImmutable::now('Asia/Ho_Chi_Minh')->addDays(6)->setTime(10, 0)->utc()
        );
    }

    public function test_record_balance_payment_idempotent_limits_and_dashboard_deposit_kpi_isolated(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        $booking = $this->createBooking([], true); // 350k total, 100k deposit -> 250k remaining

        // Reject overpaying remaining amount
        $this->actingAs($owner)->post("/admin/bookings/{$booking->id}/payments/balance", [
            'method' => 'cash',
            'amount' => 300000,
            'idempotency_key' => 'bal-over-1',
        ])->assertSessionHasErrors('balance');

        // Split payment 1: 100k cash
        $this->actingAs($owner)->post("/admin/bookings/{$booking->id}/payments/balance", [
            'method' => 'cash',
            'amount' => 100000,
            'idempotency_key' => 'bal-part-1',
            'note' => 'Thu đợt 1',
        ])->assertRedirect();

        // Duplicate idempotency key -> still only 1 row for bal-part-1
        $this->actingAs($owner)->post("/admin/bookings/{$booking->id}/payments/balance", [
            'method' => 'cash',
            'amount' => 100000,
            'idempotency_key' => 'bal-part-1',
        ])->assertRedirect();

        $this->assertSame(1, Payment::query()->where('idempotency_key', 'bal-part-1')->count());

        // Split payment 2: 150k bank_transfer
        $this->actingAs($owner)->post("/admin/bookings/{$booking->id}/payments/balance", [
            'method' => 'bank_transfer',
            'amount' => 150000,
            'idempotency_key' => 'bal-part-2',
        ])->assertRedirect();

        // Dashboard net_deposit must ONLY count deposit - refund (NOT balance!)
        $today = CarbonImmutable::now('Asia/Ho_Chi_Minh')->toDateString();
        $this->actingAs($owner)->get("/admin?from={$today}&to={$today}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.gross_deposit', 100000)
                ->where('stats.net_deposit', 100000)
            );

        // Reject balance payment on pending_payment booking
        $pending = $this->createBooking([
            'start_at_utc' => CarbonImmutable::now('Asia/Ho_Chi_Minh')->addDays(3)->setTime(14, 0)->utc(),
        ], false);
        $this->expectException(RuntimeException::class);
        app(RecordBalancePaymentAction::class)->execute($pending->id, 'cash', 10000, 'bal-pend-1', $owner->id);
    }

    public function test_internal_note_never_leaks_to_public_checkout_or_my_bookings(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        $customer = User::factory()->create(['role' => UserRole::Customer, 'email_verified_at' => now()]);
        $booking = $this->createBooking(['user_id' => $customer->id], true);

        $secretNote = 'VIP_INTERNAL_NOTE_DO_NOT_LEAK';
        $this->actingAs($owner)->patch("/admin/bookings/{$booking->id}/internal-note", [
            'internal_note' => $secretNote,
        ])->assertRedirect();

        $this->assertSame($secretNote, $booking->fresh()->internal_note);

        // Home
        $this->get('/')->assertOk()->assertDontSee($secretNote);

        // Checkout signed URL
        $checkoutUrl = URL::temporarySignedRoute('bookings.checkout', now('UTC')->addMinutes(30), ['booking' => $booking->booking_code]);
        $this->get($checkoutUrl)->assertOk()->assertDontSee($secretNote);

        // My bookings
        $this->actingAs($customer)->get('/my-bookings')->assertOk()->assertDontSee($secretNote);
    }

    public function test_admin_notifications_dedupe_isolation_and_safe_target_url(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        $customer = User::factory()->create(['role' => UserRole::Customer, 'email_verified_at' => now()]);
        $business = Business::query()->firstOrFail();

        // Confirmed webhook creates notification (deduped)
        $pending = $this->createBooking([], false);
        app(ProcessPaymentWebhookAction::class)->execute([
            'event_id' => 'evt-notif-1',
            'booking_code' => $pending->booking_code,
            'gateway_ref' => 'GW-N1',
            'amount' => $pending->deposit_amount,
            'status' => 'succeeded',
        ]);
        $this->assertSame(1, AdminNotification::query()->where('type', 'booking_confirmed')->where('booking_id', $pending->id)->count());

        // Reschedule creates notification
        $newStart = CarbonImmutable::now('Asia/Ho_Chi_Minh')->addDays(4)->setTime(11, 0)->utc();
        app(RescheduleBookingAction::class)->execute($pending->booking_code, $pending->staff_profile_id, $newStart, 'Đổi test');
        $this->assertSame(1, AdminNotification::query()->where('type', 'booking_rescheduled')->where('booking_id', $pending->id)->count());

        // Cancel creates notification
        app(CancelBookingAction::class)->execute($pending->booking_code, 'Hủy test');
        $this->assertSame(1, AdminNotification::query()->where('type', 'booking_cancelled')->where('booking_id', $pending->id)->count());

        // Dedupe & unsafe external target_url sanitized to null
        $svc = app(AdminNotificationService::class);
        $svc->record($business->id, 'late_payment_review', 'Cần rà soát', 'Nội dung', $pending->id, 'https://evil.example/phish', 'dedupe-evil-1');
        $svc->record($business->id, 'late_payment_review', 'Cần rà soát', 'Nội dung', $pending->id, 'https://evil.example/phish', 'dedupe-evil-1');
        $evil = AdminNotification::query()->where('dedupe_key', 'dedupe-evil-1')->firstOrFail();
        $this->assertNull($evil->target_url);
        $this->assertSame(1, AdminNotification::query()->where('dedupe_key', 'dedupe-evil-1')->count());

        // Guest & customer MUST NOT receive adminNotifications prop
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('adminNotifications', null));
        $this->actingAs($customer)->get('/my-bookings')->assertInertia(fn (Assert $page) => $page->where('adminNotifications', null));

        // Owner receives adminNotifications and can read-all
        $this->actingAs($owner)->get('/admin/notifications')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('adminNotifications.unread_count', fn ($c) => $c >= 4)
            );

        $this->actingAs($owner)->post('/admin/notifications/read-all')->assertRedirect();
        $this->assertSame(0, AdminNotification::query()->whereNull('read_at_utc')->count());
    }
}
