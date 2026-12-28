<?php

namespace App\Jobs;

use App\Enums\BookingStatus;
use App\Mail\BookingReminderMail;
use App\Models\Booking;
use App\Models\NotificationLog;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendBookingReminderJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $bookingId,
        public readonly string $type,
    ) {}

    public function handle(): void
    {
        if (! in_array($this->type, ['reminder_24h', 'reminder_2h'], true)) {
            return;
        }

        $booking = Booking::query()
            ->with(['business', 'service', 'staffProfile'])
            ->findOrFail($this->bookingId);

        if ($booking->status !== BookingStatus::Confirmed || empty($booking->customer_email)) {
            return;
        }

        $alreadySent = NotificationLog::query()
            ->where('booking_id', $booking->id)
            ->where('type', $this->type)
            ->exists();

        if ($alreadySent) {
            return;
        }

        Mail::to($booking->customer_email)->send(
            new BookingReminderMail($booking, $this->type)
        );

        NotificationLog::query()->create([
            'booking_id' => $booking->id,
            'type' => $this->type,
            'channel' => 'mail',
            'recipient' => $booking->customer_email,
            'sent_at_utc' => CarbonImmutable::now('UTC'),
        ]);
    }
}
