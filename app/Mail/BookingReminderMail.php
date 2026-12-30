<?php

namespace App\Mail;

use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class BookingReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Booking $booking,
        public readonly string $type,
        public readonly int $paidDepositAmount = 0,
    ) {}

    public function envelope(): Envelope
    {
        $brandName = $this->booking->business?->name ?: 'Mộc Nhiên Spa';
        $label = $this->type === 'reminder_2h' ? 'Còn 2 giờ' : 'Còn 24 giờ';

        return new Envelope(
            subject: "[{$brandName}] Nhắc lịch ({$label}) — {$this->booking->booking_code}",
        );
    }

    public function content(): Content
    {
        $business = $this->booking->business;
        $brandName = $business?->name ?: 'Mộc Nhiên Spa';
        $timezone = $business?->timezone ?: 'Asia/Ho_Chi_Minh';
        $startLocal = CarbonImmutable::instance($this->booking->start_at_utc)
            ->setTimezone($timezone)
            ->format('H:i d/m/Y');

        $remainingAmount = max(0, (int) $this->booking->total_amount - $this->paidDepositAmount);
        $manageUrl = URL::temporarySignedRoute(
            'bookings.checkout',
            now('UTC')->addDays(7),
            ['booking' => $this->booking->booking_code]
        );

        return new Content(
            view: 'emails.booking-reminder',
            text: 'emails.booking-reminder-text',
            with: [
                'booking' => $this->booking,
                'brandName' => $brandName,
                'businessAddress' => $business?->address ?? null,
                'businessPhone' => $business?->phone ?? null,
                'paidDepositAmount' => $this->paidDepositAmount,
                'remainingAmount' => $remainingAmount,
                'manageUrl' => $manageUrl,
                'type' => $this->type,
                'windowLabel' => $this->type === 'reminder_2h' ? 'còn khoảng 2 giờ' : 'còn khoảng 24 giờ',
                'timezone' => $timezone,
                'startLocal' => $startLocal,
            ],
        );
    }
}
