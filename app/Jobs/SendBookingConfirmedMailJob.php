<?php

namespace App\Jobs;

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\NotificationLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendBookingConfirmedMailJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $bookingId,
    ) {}

    public function handle(): void
    {
        $booking = Booking::query()
            ->with(['business', 'service', 'staffProfile'])
            ->findOrFail($this->bookingId);

        if (empty($booking->customer_email)) {
            return;
        }

        $log = NotificationLog::claim($booking->id, 'receipt', $booking->customer_email);
        if ($log === null) {
            return;
        }

        $paidDepositAmount = (int) $booking->payments()
            ->where('type', PaymentType::Deposit->value)
            ->where('status', PaymentStatus::Succeeded->value)
            ->sum('amount');

        $pdfPath = "receipts/{$booking->booking_code}.pdf";

        try {
            Mail::to($booking->customer_email)->send(
                new BookingConfirmedMail($booking, $paidDepositAmount, $pdfPath)
            );
        } catch (Throwable $e) {
            $log->delete();
            throw $e;
        }
    }
}
