<?php

namespace Tests\Feature;

use App\Actions\Booking\CreateBookingAction;
use App\Actions\Payment\ProcessPaymentWebhookAction;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Jobs\GenerateReceiptPdfJob;
use App\Jobs\SendBookingConfirmedMailJob;
use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\NotificationLog;
use App\Models\Payment;
use App\Models\Service;
use App\Models\StaffProfile;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReceiptAndMailJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function createBooking(?string $email = 'khach@yahoo.com'): Booking
    {
        $service = Service::query()->firstOrFail();
        $staff = StaffProfile::query()->orderBy('id')->firstOrFail();

        return (new CreateBookingAction())->execute([
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => CarbonImmutable::now('UTC')->addDays(2)->setTime(7, 0),
            'customer_name' => 'Nguyễn Minh Anh',
            'customer_phone' => '0901234567',
            'customer_email' => $email,
        ]);
    }

    public function test_webhook_confirm_dispatches_receipt_and_mail_chain_after_commit(): void
    {
        $booking = $this->createBooking();
        Bus::fake([GenerateReceiptPdfJob::class, SendBookingConfirmedMailJob::class]);

        app(ProcessPaymentWebhookAction::class)->execute([
            'event_id' => 'evt-pdf-chain-001',
            'booking_code' => $booking->booking_code,
            'gateway_ref' => 'GW-PDF-CHAIN-001',
            'amount' => $booking->deposit_amount,
            'status' => 'succeeded',
            'provider' => 'mock',
        ]);

        Bus::assertChained([
            GenerateReceiptPdfJob::class,
            SendBookingConfirmedMailJob::class,
        ]);
    }

    public function test_generate_receipt_pdf_job_writes_pdf_to_private_local_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $booking = $this->createBooking();
        Payment::query()->create([
            'booking_id' => $booking->id,
            'type' => PaymentType::Deposit,
            'status' => PaymentStatus::Succeeded,
            'amount' => $booking->deposit_amount,
            'provider' => 'mock',
            'gateway_ref' => 'GW-PDF-001',
            'idempotency_key' => 'idem-pdf-001',
            'paid_at_utc' => CarbonImmutable::now('UTC'),
        ]);

        (new GenerateReceiptPdfJob($booking->id))->handle();

        $path = "receipts/{$booking->booking_code}.pdf";
        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);

        $bytes = Storage::disk('local')->get($path);
        $this->assertStringStartsWith('%PDF-', (string) $bytes);
    }

    public function test_send_booking_confirmed_mail_job_attaches_pdf_and_deduplicates(): void
    {
        Storage::fake('local');
        Mail::fake();

        $booking = $this->createBooking('khach@yahoo.com');
        $pdfPath = "receipts/{$booking->booking_code}.pdf";
        Storage::disk('local')->put($pdfPath, '%PDF-1.4 fake receipt');

        (new SendBookingConfirmedMailJob($booking->id))->handle();
        (new SendBookingConfirmedMailJob($booking->id))->handle();

        Mail::assertSent(BookingConfirmedMail::class, 1);
        Mail::assertSent(BookingConfirmedMail::class, function (BookingConfirmedMail $mail) use ($booking): bool {
            return $mail->hasTo('khach@yahoo.com')
                && $mail->booking->id === $booking->id
                && count($mail->attachments()) === 1;
        });

        $this->assertSame(
            1,
            NotificationLog::query()->where('booking_id', $booking->id)->where('type', 'receipt')->count()
        );
    }

    public function test_send_booking_confirmed_mail_job_skips_safely_when_email_is_null(): void
    {
        Storage::fake('local');
        Mail::fake();

        $booking = $this->createBooking(null);

        (new SendBookingConfirmedMailJob($booking->id))->handle();

        Mail::assertNothingSent();
        $this->assertSame(0, NotificationLog::query()->count());
    }
}
