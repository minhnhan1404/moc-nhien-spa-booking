<?php

namespace App\Jobs;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Mail\BookingCancelledMail;
use App\Models\Booking;
use App\Models\NotificationLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendBookingCancelledMailJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $bookingId,
        public readonly ?string $reason = null,
    ) {}

    public function handle(): void
    {
        $booking = Booking::query()
            ->with(['business', 'service', 'staffProfile'])
            ->findOrFail($this->bookingId);

        if ($booking->status !== BookingStatus::Cancelled || empty($booking->customer_email)) {
            return;
        }

        $log = NotificationLog::claim($booking->id, 'cancelled', $booking->customer_email);
        if ($log === null) {
            return;
        }

        $refundAmount = (int) $booking->payments()
            ->where('type', PaymentType::Refund->value)
            ->where('status', PaymentStatus::Succeeded->value)
            ->sum('amount');

        try {
            Mail::to($booking->customer_email)->send(
                new BookingCancelledMail($booking, $refundAmount, $this->reason)
            );
        } catch (Throwable $e) {
            $log->delete();
            throw $e;
        }
    }
}
