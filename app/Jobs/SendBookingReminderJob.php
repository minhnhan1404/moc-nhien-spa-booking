<?php

namespace App\Jobs;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Mail\BookingReminderMail;
use App\Models\Booking;
use App\Models\NotificationLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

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

        $log = NotificationLog::claim($booking->id, $this->type, $booking->customer_email);
        if ($log === null) {
            return;
        }

        $paidDepositAmount = (int) $booking->payments()
            ->where('type', PaymentType::Deposit->value)
            ->where('status', PaymentStatus::Succeeded->value)
            ->sum('amount');

        try {
            Mail::to($booking->customer_email)->send(
                new BookingReminderMail($booking, $this->type, $paidDepositAmount)
            );
        } catch (Throwable $e) {
            $log->delete();
            throw $e;
        }
    }
}
