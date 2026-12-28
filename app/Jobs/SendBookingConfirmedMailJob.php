<?php

namespace App\Jobs;

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Mail\BookingConfirmedMail;
use App\Models\Booking;
use App\Models\NotificationLog;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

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

        $alreadySent = NotificationLog::query()
            ->where('booking_id', $booking->id)
            ->where('type', 'receipt')
            ->exists();

        if ($alreadySent) {
            return;
        }

        $paidDepositAmount = (int) $booking->payments()
            ->where('type', PaymentType::Deposit->value)
            ->where('status', PaymentStatus::Succeeded->value)
            ->sum('amount');

        $pdfPath = "receipts/{$booking->booking_code}.pdf";

        Mail::to($booking->customer_email)->send(
            new BookingConfirmedMail($booking, $paidDepositAmount, $pdfPath)
        );

        NotificationLog::query()->create([
            'booking_id' => $booking->id,
            'type' => 'receipt',
            'channel' => 'mail',
            'recipient' => $booking->customer_email,
            'sent_at_utc' => CarbonImmutable::now('UTC'),
        ]);
    }
}
