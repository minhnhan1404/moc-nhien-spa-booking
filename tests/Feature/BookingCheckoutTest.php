<?php

namespace Tests\Feature;

use App\Actions\Booking\CreateBookingAction;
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
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BookingCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function createPendingBooking(): Booking
    {
        $service = Service::query()->firstOrFail();
        $staff = StaffProfile::query()->firstOrFail();

        return (new CreateBookingAction())->execute([
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => CarbonImmutable::now('UTC')->addDay()->setTime(7, 0, 0),
            'customer_name' => 'Nguyễn Minh Anh',
            'customer_phone' => '0901234567',
            'customer_email' => 'minhanh@example.com',
        ]);
    }

    public function test_store_booking_redirects_to_signed_checkout_url(): void
    {
        $service = Service::query()->firstOrFail();
        $staff = StaffProfile::query()->firstOrFail();

        $response = $this->post('/bookings', [
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => CarbonImmutable::now('UTC')->addDay()->setTime(8, 0, 0)->toIso8601String(),
            'customer_name' => 'Trần An',
            'customer_phone' => '0901112223',
        ]);

        $booking = Booking::query()->firstOrFail();
        $location = $response->headers->get('Location');

        $response->assertRedirect();
        $this->assertStringContainsString("/bookings/{$booking->booking_code}/checkout", (string) $location);
        $this->assertStringContainsString('signature=', (string) $location);
    }

    public function test_signed_checkout_get_renders_page_and_unsigned_is_forbidden(): void
    {
        $booking = $this->createPendingBooking();

        // Unsigned GET must return 403.
        $this->get("/bookings/{$booking->booking_code}/checkout")->assertForbidden();

        // Expired signature must return 403.
        $expiredUrl = URL::temporarySignedRoute(
            'bookings.checkout',
            now()->subMinute(),
            ['booking' => $booking->booking_code]
        );
        $this->get($expiredUrl)->assertForbidden();

        // Valid signed GET must render Checkout Inertia page.
        $signedUrl = URL::temporarySignedRoute(
            'bookings.checkout',
            now()->addMinutes(15),
            ['booking' => $booking->booking_code]
        );
        $this->get($signedUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Booking/Checkout')
                ->where('booking.booking_code', $booking->booking_code)
                ->where('booking.deposit_amount', $booking->deposit_amount)
                ->has('policy')
            );
    }

    public function test_valid_payment_creates_one_payment_row_and_confirms_booking(): void
    {
        $booking = $this->createPendingBooking();

        $payUrl = URL::temporarySignedRoute(
            'bookings.pay',
            now()->addMinutes(15),
            ['booking' => $booking->booking_code]
        );

        $response = $this->post($payUrl, [
            'idempotency_key' => 'idem-valid-001',
        ]);

        $response->assertRedirect();
        $booking->refresh();

        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertSame(1, Payment::query()->count());
        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'type' => PaymentType::Deposit->value,
            'status' => PaymentStatus::Succeeded->value,
            'amount' => $booking->deposit_amount,
            'idempotency_key' => 'idem-valid-001',
        ]);
        $this->assertDatabaseHas('booking_status_logs', [
            'booking_id' => $booking->id,
            'from_status' => BookingStatus::PendingPayment->value,
            'to_status' => BookingStatus::Confirmed->value,
        ]);
    }

    public function test_duplicate_idempotency_key_creates_only_one_payment_row(): void
    {
        $booking = $this->createPendingBooking();

        $payUrl = URL::temporarySignedRoute(
            'bookings.pay',
            now()->addMinutes(15),
            ['booking' => $booking->booking_code]
        );

        $this->post($payUrl, ['idempotency_key' => 'idem-dup-001'])->assertRedirect();
        $this->post($payUrl, ['idempotency_key' => 'idem-dup-001'])->assertRedirect();

        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);
    }

    public function test_tampered_amount_is_ignored_and_server_deposit_amount_is_recorded(): void
    {
        $booking = $this->createPendingBooking();
        $this->assertGreaterThan(1000, $booking->deposit_amount);

        $payUrl = URL::temporarySignedRoute(
            'bookings.pay',
            now()->addMinutes(15),
            ['booking' => $booking->booking_code]
        );

        $this->post($payUrl, [
            'idempotency_key' => 'idem-tamper-001',
            'amount' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'amount' => $booking->deposit_amount,
            'idempotency_key' => 'idem-tamper-001',
        ]);
    }

    public function test_invalid_or_expired_signature_on_post_returns_403(): void
    {
        $booking = $this->createPendingBooking();

        $this->post("/bookings/{$booking->booking_code}/pay", [
            'idempotency_key' => 'idem-unsigned-001',
        ])->assertForbidden();

        $expiredPayUrl = URL::temporarySignedRoute(
            'bookings.pay',
            now()->subMinute(),
            ['booking' => $booking->booking_code]
        );
        $this->post($expiredPayUrl, [
            'idempotency_key' => 'idem-expired-sig-001',
        ])->assertForbidden();

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(BookingStatus::PendingPayment, $booking->fresh()->status);
    }

    public function test_payment_after_hold_expires_is_rejected_without_changing_status(): void
    {
        $booking = $this->createPendingBooking();
        $booking->update(['hold_expires_at' => CarbonImmutable::now('UTC')->subMinute()]);

        $payUrl = URL::temporarySignedRoute(
            'bookings.pay',
            now()->addMinutes(15),
            ['booking' => $booking->booking_code]
        );

        $response = $this->post($payUrl, [
            'idempotency_key' => 'idem-late-001',
        ]);

        $response->assertSessionHasErrors('payment');
        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(BookingStatus::PendingPayment, $booking->fresh()->status);
    }
}
