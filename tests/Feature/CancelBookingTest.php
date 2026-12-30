<?php

namespace Tests\Feature;

use App\Actions\Booking\CreateBookingAction;
use App\Actions\Payment\IssueRefundAction;
use App\Actions\Payment\PayBookingDepositAction;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Service;
use App\Models\StaffProfile;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Tests\TestCase;

class CancelBookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-30 03:00:00', 'UTC'));
        $this->seed();
        // Relative-hour cancellation tests (2h/12h/30h from now) must pass at any clock hour.
        \App\Models\BusinessHour::query()->update(['is_open' => true, 'open_time' => '00:00:00', 'close_time' => '23:59:00']);
        \App\Models\StaffSchedule::query()->update(['is_working' => true, 'start_time' => '00:00:00', 'end_time' => '23:59:00']);
    }

    private function createBookingHoursFromNow(int $hours, bool $confirmed = true): Booking
    {
        $service = Service::query()->firstOrFail();
        $staff = StaffProfile::query()->firstOrFail();

        $startUtc = CarbonImmutable::now('UTC')->addHours($hours);
        $booking = (new CreateBookingAction())->execute([
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => $startUtc,
            'customer_name' => 'Khách Hủy',
            'customer_phone' => '0901234567',
        ]);

        if ($confirmed) {
            app(PayBookingDepositAction::class)->execute($booking->booking_code, 'pay-' . $booking->booking_code);
            $booking->refresh();
        }

        return $booking;
    }

    private function cancelUrl(Booking $booking, int $minutesValid = 15): string
    {
        return URL::temporarySignedRoute(
            'bookings.cancel',
            now('UTC')->addMinutes($minutesValid),
            ['booking' => $booking->booking_code]
        );
    }

    public function test_cancel_confirmed_24h_or_more_refunds_100_percent(): void
    {
        $booking = $this->createBookingHoursFromNow(30, true);

        $response = $this->post($this->cancelUrl($booking), ['reason' => 'Đổi kế hoạch']);
        $response->assertRedirect();

        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'type' => PaymentType::Refund->value,
            'status' => PaymentStatus::Succeeded->value,
            'amount' => $booking->deposit_amount,
            'idempotency_key' => "refund:{$booking->booking_code}",
        ]);
        $this->assertSame(
            1,
            $booking->statusLogs()->where('to_status', BookingStatus::Cancelled->value)->count()
        );
    }

    public function test_cancel_confirmed_between_6h_and_24h_refunds_50_percent(): void
    {
        $booking = $this->createBookingHoursFromNow(12, true);
        $expectedRefund = (int) round($booking->deposit_amount * 50 / 100);

        $this->post($this->cancelUrl($booking), ['reason' => 'Bận đột xuất'])->assertRedirect();

        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'type' => PaymentType::Refund->value,
            'status' => PaymentStatus::Succeeded->value,
            'amount' => $expectedRefund,
            'idempotency_key' => "refund:{$booking->booking_code}",
        ]);
    }

    public function test_cancel_confirmed_under_6h_refunds_0_and_creates_no_refund_row(): void
    {
        $booking = $this->createBookingHoursFromNow(2, true);

        $this->post($this->cancelUrl($booking), ['reason' => 'Không kịp giờ'])->assertRedirect();

        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
        $this->assertSame(
            0,
            Payment::query()->where('booking_id', $booking->id)->where('type', PaymentType::Refund->value)->count()
        );
    }

    public function test_cancel_pending_payment_creates_no_refund_row(): void
    {
        $booking = $this->createBookingHoursFromNow(30, false);

        $this->post($this->cancelUrl($booking))->assertRedirect();

        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
        $this->assertSame(0, Payment::query()->where('booking_id', $booking->id)->count());
    }

    public function test_duplicate_cancel_is_blocked_and_creates_only_one_refund(): void
    {
        $booking = $this->createBookingHoursFromNow(30, true);
        $url = $this->cancelUrl($booking);

        $this->post($url)->assertRedirect();
        $second = $this->post($url);
        $second->assertSessionHasErrors('cancellation');

        $this->assertSame(
            1,
            Payment::query()->where('booking_id', $booking->id)->where('type', PaymentType::Refund->value)->count()
        );
    }

    public function test_tampered_refund_amount_and_percent_are_ignored(): void
    {
        $booking = $this->createBookingHoursFromNow(12, true);
        $expectedRefund = (int) round($booking->deposit_amount * 50 / 100);

        $this->post($this->cancelUrl($booking), [
            'reason' => 'Test tamper',
            'refund_amount' => 9999999,
            'refund_percent' => 100,
        ])->assertRedirect();

        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'type' => PaymentType::Refund->value,
            'amount' => $expectedRefund,
        ]);
    }

    public function test_missing_or_invalid_signed_url_returns_403(): void
    {
        $booking = $this->createBookingHoursFromNow(30, true);

        $this->post("/bookings/{$booking->booking_code}/cancel")->assertForbidden();
        $this->post($this->cancelUrl($booking, -1))->assertForbidden();
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);
    }

    public function test_cannot_cancel_expired_or_late_payment_review_booking(): void
    {
        $expired = $this->createBookingHoursFromNow(30, false);
        $expired->update(['status' => BookingStatus::Expired]);
        $this->post($this->cancelUrl($expired))->assertSessionHasErrors('cancellation');
        $this->assertSame(BookingStatus::Expired, $expired->fresh()->status);

        $review = $this->createBookingHoursFromNow(40, false);
        $review->update(['status' => BookingStatus::LatePaymentReview]);
        $this->post($this->cancelUrl($review))->assertSessionHasErrors('cancellation');
        $this->assertSame(BookingStatus::LatePaymentReview, $review->fresh()->status);
    }

    public function test_issue_refund_action_blocks_exceeding_refundable_balance(): void
    {
        $booking = $this->createBookingHoursFromNow(30, true);

        $this->expectException(RuntimeException::class);
        app(IssueRefundAction::class)->execute(
            $booking,
            $booking->deposit_amount + 1,
            "refund:{$booking->booking_code}",
            'Over-refund attempt'
        );
    }
}
