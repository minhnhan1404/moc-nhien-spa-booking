<?php

namespace App\Mail;

use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BookingCancelledMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Booking $booking,
        public readonly int $refundAmount,
        public readonly ?string $reason = null,
    ) {}

    public function envelope(): Envelope
    {
        $brandName = $this->booking->business?->name ?: 'Mộc Nhiên Spa';

        return new Envelope(
            subject: "[{$brandName}] Xác nhận hủy lịch hẹn #{$this->booking->booking_code}",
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

        return new Content(
            view: 'emails.booking-cancelled',
            text: 'emails.booking-cancelled-text',
            with: [
                'booking' => $this->booking,
                'brandName' => $brandName,
                'businessAddress' => $business?->address ?? null,
                'businessPhone' => $business?->phone ?? null,
                'refundAmount' => max(0, $this->refundAmount),
                'reason' => $this->reason ? trim($this->reason) : null,
                'rebookUrl' => url('/'),
                'timezone' => $timezone,
                'startLocal' => $startLocal,
            ],
        );
    }
}
