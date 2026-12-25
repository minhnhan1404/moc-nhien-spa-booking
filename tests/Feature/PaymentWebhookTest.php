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
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    private string $secret = 'test-webhook-secret-key';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Config::set('services.payments.mock_webhook_secret', $this->secret);
    }

    private function createBooking(CarbonImmutable $startAtUtc, string $phone = '0901234567'): Booking
    {
        $service = Service::query()->firstOrFail();
        $staff = StaffProfile::query()->firstOrFail();

        return (new CreateBookingAction())->execute([
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => $startAtUtc,
            'customer_name' => 'Khách Webhook',
            'customer_phone' => $phone,
        ]);
    }

    private function postSignedWebhook(array $payload, ?string $signatureOverride = null)
    {
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = $signatureOverride ?? hash_hmac('sha256', $raw, $this->secret);

        $headers = ['Content-Type' => 'application/json'];
        if ($signature !== '') {
            $headers['X-Webhook-Signature'] = $signature;
        }

        return $this->call(
            'POST',
            '/api/webhooks/payments/mock',
            [],
            [],
            [],
            collect($headers)->mapWithKeys(function ($value, $key) {
                if (strtolower($key) === 'content-type') {
                    return ['CONTENT_TYPE' => $value];
                }

                return ['HTTP_' . strtoupper(str_replace('-', '_', $key)) => $value];
            })->all(),
            $raw
        );
    }

    public function test_missing_or_invalid_signature_returns_401_and_changes_nothing(): void
    {
        $booking = $this->createBooking(CarbonImmutable::now('UTC')->addDay()->setTime(7, 0));

        $payload = [
            'event_id' => 'evt-sig-001',
            'booking_code' => $booking->booking_code,
            'gateway_ref' => 'GW-SIG-001',
            'amount' => $booking->deposit_amount,
            'status' => 'succeeded',
        ];

        $this->postSignedWebhook($payload, '')->assertUnauthorized();
        $this->postSignedWebhook($payload, 'invalid-hmac')->assertUnauthorized();

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(BookingStatus::PendingPayment, $booking->fresh()->status);
    }

    public function test_valid_webhook_confirms_booking_and_creates_one_payment_and_log(): void
    {
        $booking = $this->createBooking(CarbonImmutable::now('UTC')->addDay()->setTime(7, 0));

        $response = $this->postSignedWebhook([
            'event_id' => 'evt-ok-001',
            'booking_code' => $booking->booking_code,
            'gateway_ref' => 'GW-OK-001',
            'amount' => $booking->deposit_amount,
            'status' => 'succeeded',
        ]);

        $response->assertOk();
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);
        $this->assertSame(1, Payment::query()->count());
        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'type' => PaymentType::Deposit->value,
            'status' => PaymentStatus::Succeeded->value,
            'amount' => $booking->deposit_amount,
            'idempotency_key' => 'evt-ok-001',
            'gateway_ref' => 'GW-OK-001',
        ]);
        $this->assertSame(
            1,
            $booking->statusLogs()->where('to_status', BookingStatus::Confirmed->value)->count()
        );
    }

    public function test_duplicate_webhook_event_id_is_idempotent(): void
    {
        $booking = $this->createBooking(CarbonImmutable::now('UTC')->addDay()->setTime(8, 0));

        $payload = [
            'event_id' => 'evt-dup-001',
            'booking_code' => $booking->booking_code,
            'gateway_ref' => 'GW-DUP-001',
            'amount' => $booking->deposit_amount,
            'status' => 'succeeded',
        ];

        $this->postSignedWebhook($payload)->assertOk();
        $this->postSignedWebhook($payload)->assertOk();

        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(
            1,
            $booking->statusLogs()->where('to_status', BookingStatus::Confirmed->value)->count()
        );
    }

    public function test_mismatched_amount_is_rejected_and_does_not_confirm_booking(): void
    {
        $booking = $this->createBooking(CarbonImmutable::now('UTC')->addDay()->setTime(9, 0));

        $response = $this->postSignedWebhook([
            'event_id' => 'evt-amt-001',
            'booking_code' => $booking->booking_code,
            'gateway_ref' => 'GW-AMT-001',
            'amount' => $booking->deposit_amount - 1000,
            'status' => 'succeeded',
        ]);

        $response->assertStatus(422);
        $this->assertSame(BookingStatus::PendingPayment, $booking->fresh()->status);
        $this->assertSame(0, Payment::query()->where('status', PaymentStatus::Succeeded->value)->count());
    }

    public function test_late_webhook_when_expired_and_slot_taken_flags_late_payment_review(): void
    {
        $slotStart = CarbonImmutable::now('UTC')->addDay()->setTime(10, 0);
        $expiredBooking = $this->createBooking($slotStart, '0900000001');
        $expiredBooking->update([
            'status' => BookingStatus::Expired,
            'hold_expires_at' => CarbonImmutable::now('UTC')->subMinutes(5),
        ]);

        // Another customer now holds the exact same slot.
        $replacementBooking = $this->createBooking($slotStart, '0900000002');

        $response = $this->postSignedWebhook([
            'event_id' => 'evt-late-taken-001',
            'booking_code' => $expiredBooking->booking_code,
            'gateway_ref' => 'GW-LATE-TAKEN-001',
            'amount' => $expiredBooking->deposit_amount,
            'status' => 'succeeded',
        ]);

        $response->assertOk();
        $this->assertSame(BookingStatus::LatePaymentReview, $expiredBooking->fresh()->status);
        $this->assertSame(BookingStatus::PendingPayment, $replacementBooking->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'booking_id' => $expiredBooking->id,
            'status' => PaymentStatus::Succeeded->value,
            'idempotency_key' => 'evt-late-taken-001',
        ]);
        $this->assertDatabaseHas('booking_status_logs', [
            'booking_id' => $expiredBooking->id,
            'to_status' => BookingStatus::LatePaymentReview->value,
        ]);
    }

    public function test_late_webhook_when_expired_and_slot_free_recovers_to_confirmed(): void
    {
        $slotStart = CarbonImmutable::now('UTC')->addDay()->setTime(11, 0);
        $expiredBooking = $this->createBooking($slotStart);
        $expiredBooking->update([
            'status' => BookingStatus::Expired,
            'hold_expires_at' => CarbonImmutable::now('UTC')->subMinutes(5),
        ]);

        $response = $this->postSignedWebhook([
            'event_id' => 'evt-late-free-001',
            'booking_code' => $expiredBooking->booking_code,
            'gateway_ref' => 'GW-LATE-FREE-001',
            'amount' => $expiredBooking->deposit_amount,
            'status' => 'succeeded',
        ]);

        $response->assertOk();
        $this->assertSame(BookingStatus::Confirmed, $expiredBooking->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'booking_id' => $expiredBooking->id,
            'status' => PaymentStatus::Succeeded->value,
            'idempotency_key' => 'evt-late-free-001',
        ]);
        $log = $expiredBooking->statusLogs()->where('to_status', BookingStatus::Confirmed->value)->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('recovered_from_late_payment', (string) $log->reason);
    }
}
