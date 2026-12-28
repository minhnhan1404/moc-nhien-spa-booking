<?php

namespace Tests\Feature;

use App\Actions\Booking\CreateBookingAction;
use App\Actions\Payment\PayBookingDepositAction;
use App\Enums\BookingStatus;
use App\Events\SlotReleased;
use App\Jobs\SendBookingReminderJob;
use App\Mail\BookingReminderMail;
use App\Models\Booking;
use App\Models\NotificationLog;
use App\Models\Service;
use App\Models\StaffProfile;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BookingSchedulingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function createBooking(CarbonImmutable $startAtUtc, bool $confirmed = false, ?string $email = 'khach@yahoo.com'): Booking
    {
        $service = Service::query()->firstOrFail();
        $staff = StaffProfile::query()->orderBy('id')->firstOrFail();

        $booking = (new CreateBookingAction())->execute([
            'service_id' => $service->id,
            'staff_profile_id' => $staff->id,
            'start_at_utc' => $startAtUtc,
            'customer_name' => 'Khách Lịch Hẹn',
            'customer_phone' => '0901234567',
            'customer_email' => $email,
        ]);

        if ($confirmed) {
            app(PayBookingDepositAction::class)->execute($booking->booking_code, 'pay-' . $booking->booking_code);
            $booking->refresh();
        }

        return $booking;
    }

    public function test_expire_stale_command_expires_overdue_holds_and_releases_slot(): void
    {
        $overdue = $this->createBooking(CarbonImmutable::now('UTC')->addDay()->setTime(7, 0), false);
        $overdue->update(['hold_expires_at' => CarbonImmutable::now('UTC')->subMinute()]);

        $activeHold = $this->createBooking(CarbonImmutable::now('UTC')->addDay()->setTime(9, 0), false);
        $confirmed = $this->createBooking(CarbonImmutable::now('UTC')->addDay()->setTime(11, 0), true);

        Event::fake([SlotReleased::class]);

        $exitCode = Artisan::call('bookings:expire-stale');
        $this->assertSame(0, $exitCode);

        $this->assertSame(BookingStatus::Expired, $overdue->fresh()->status);
        $this->assertSame(BookingStatus::PendingPayment, $activeHold->fresh()->status);
        $this->assertSame(BookingStatus::Confirmed, $confirmed->fresh()->status);

        $this->assertDatabaseHas('booking_status_logs', [
            'booking_id' => $overdue->id,
            'from_status' => BookingStatus::PendingPayment->value,
            'to_status' => BookingStatus::Expired->value,
        ]);

        Event::assertDispatched(SlotReleased::class, 1);
    }

    public function test_send_booking_reminder_job_sends_mail_and_deduplicates(): void
    {
        Mail::fake();

        $booking = $this->createBooking(CarbonImmutable::now('UTC')->addHours(24), true, 'khach@yahoo.com');

        (new SendBookingReminderJob($booking->id, 'reminder_24h'))->handle();
        (new SendBookingReminderJob($booking->id, 'reminder_24h'))->handle();

        Mail::assertSent(BookingReminderMail::class, 1);
        Mail::assertSent(BookingReminderMail::class, function (BookingReminderMail $mail) use ($booking): bool {
            return $mail->hasTo('khach@yahoo.com')
                && $mail->booking->id === $booking->id
                && $mail->type === 'reminder_24h';
        });

        $this->assertSame(
            1,
            NotificationLog::query()
                ->where('booking_id', $booking->id)
                ->where('type', 'reminder_24h')
                ->count()
        );
    }

    public function test_send_booking_reminder_job_skips_when_email_null_or_not_confirmed(): void
    {
        Mail::fake();

        $noEmail = $this->createBooking(CarbonImmutable::now('UTC')->addHours(24), true, null);
        $pending = $this->createBooking(CarbonImmutable::now('UTC')->addHours(2), false, 'khach@yahoo.com');

        (new SendBookingReminderJob($noEmail->id, 'reminder_24h'))->handle();
        (new SendBookingReminderJob($pending->id, 'reminder_2h'))->handle();

        Mail::assertNothingSent();
        $this->assertSame(0, NotificationLog::query()->count());
    }

    public function test_send_reminders_command_dispatches_jobs_for_24h_and_2h_windows(): void
    {
        $now = CarbonImmutable::now('UTC');
        $in24h = $this->createBooking($now->addHours(24), true, 'a@yahoo.com');
        $in2h = $this->createBooking($now->addHours(2), true, 'b@yahoo.com');
        $farFuture = $this->createBooking($now->addDays(3), true, 'c@yahoo.com');

        Queue::fake();

        $exitCode = Artisan::call('bookings:send-reminders');
        $this->assertSame(0, $exitCode);

        Queue::assertPushed(SendBookingReminderJob::class, function (SendBookingReminderJob $job) use ($in24h): bool {
            return $job->bookingId === $in24h->id && $job->type === 'reminder_24h';
        });
        Queue::assertPushed(SendBookingReminderJob::class, function (SendBookingReminderJob $job) use ($in2h): bool {
            return $job->bookingId === $in2h->id && $job->type === 'reminder_2h';
        });
        Queue::assertNotPushed(SendBookingReminderJob::class, function (SendBookingReminderJob $job) use ($farFuture): bool {
            return $job->bookingId === $farFuture->id;
        });
    }
}
