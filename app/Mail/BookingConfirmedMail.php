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
use Illuminate\Support\Facades\URL;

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
        $brandName = $this->booking->business?->name ?: 'Mộc Nhiên Spa';

        return new Envelope(
            subject: "[{$brandName}] Xác nhận đặt lịch {$this->booking->booking_code}",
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

        $subtotalAmount = (int) ($this->booking->subtotal_amount ?? $this->booking->total_amount);
        $discountAmount = (int) ($this->booking->discount_amount ?? 0);
        $totalAmount = (int) $this->booking->total_amount;
        $remainingAmount = max(0, $totalAmount - $this->paidDepositAmount);

        $manageUrl = URL::temporarySignedRoute(
            'bookings.checkout',
            now('UTC')->addDays(7),
            ['booking' => $this->booking->booking_code]
        );

        return new Content(
            view: 'emails.booking-confirmed',
            text: 'emails.booking-confirmed-text',
            with: [
                'booking' => $this->booking,
                'brandName' => $brandName,
                'businessAddress' => $business?->address ?? null,
                'businessPhone' => $business?->phone ?? null,
                'subtotalAmount' => $subtotalAmount,
                'discountAmount' => $discountAmount,
                'totalAmount' => $totalAmount,
                'paidDepositAmount' => $this->paidDepositAmount,
                'remainingAmount' => $remainingAmount,
                'hasAttachment' => $this->hasReceiptAttachment(),
                'manageUrl' => $manageUrl,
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
        if (! $this->hasReceiptAttachment()) {
            return [];
        }

        return [
            Attachment::fromStorageDisk('local', (string) $this->receiptDiskPath)
                ->as("bien-nhan-{$this->booking->booking_code}.pdf")
                ->withMime('application/pdf'),
        ];
    }

    private function hasReceiptAttachment(): bool
    {
        return $this->receiptDiskPath !== null && Storage::disk('local')->exists($this->receiptDiskPath);
    }
}
