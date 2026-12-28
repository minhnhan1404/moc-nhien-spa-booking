<?php

namespace App\Mail;

use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Booking $booking,
        public readonly string $type,
    ) {}

    public function envelope(): Envelope
    {
        $label = $this->type === 'reminder_2h' ? 'Còn 2 giờ' : 'Còn 24 giờ';

        return new Envelope(
            subject: "[{$this->booking->business->name}] Nhắc lịch ({$label}) — {$this->booking->booking_code}",
        );
    }

    public function content(): Content
    {
        $timezone = $this->booking->business->timezone ?: 'Asia/Ho_Chi_Minh';
        $startLocal = CarbonImmutable::instance($this->booking->start_at_utc)
            ->setTimezone($timezone)
            ->format('H:i d/m/Y');

        return new Content(
            view: 'emails.booking-reminder',
            with: [
                'booking' => $this->booking,
                'type' => $this->type,
                'windowLabel' => $this->type === 'reminder_2h' ? 'còn khoảng 2 giờ' : 'còn khoảng 24 giờ',
                'timezone' => $timezone,
                'startLocal' => $startLocal,
            ],
        );
    }
}
