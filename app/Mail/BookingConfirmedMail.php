<?php

namespace App\Mail;

use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class BookingConfirmedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Booking $booking,
        public readonly int $paidDepositAmount,
        public readonly ?string $receiptDiskPath = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[{$this->booking->business->name}] Xác nhận đặt lịch {$this->booking->booking_code}",
        );
    }

    public function content(): Content
    {
        $timezone = $this->booking->business->timezone ?: 'Asia/Ho_Chi_Minh';
        $startLocal = CarbonImmutable::instance($this->booking->start_at_utc)
            ->setTimezone($timezone)
            ->format('H:i d/m/Y');

        return new Content(
            view: 'emails.booking-confirmed',
            with: [
                'booking' => $this->booking,
                'paidDepositAmount' => $this->paidDepositAmount,
                'timezone' => $timezone,
                'startLocal' => $startLocal,
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        if ($this->receiptDiskPath === null || ! Storage::disk('local')->exists($this->receiptDiskPath)) {
            return [];
        }

        return [
            Attachment::fromStorageDisk('local', $this->receiptDiskPath)
                ->as("bien-nhan-{$this->booking->booking_code}.pdf")
                ->withMime('application/pdf'),
        ];
    }
}
