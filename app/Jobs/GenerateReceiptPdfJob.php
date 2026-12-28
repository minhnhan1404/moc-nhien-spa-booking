<?php

namespace App\Jobs;

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Booking;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class GenerateReceiptPdfJob implements ShouldQueue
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

        $paidDepositAmount = (int) $booking->payments()
            ->where('type', PaymentType::Deposit->value)
            ->where('status', PaymentStatus::Succeeded->value)
            ->sum('amount');

        $timezone = $booking->business->timezone ?: 'Asia/Ho_Chi_Minh';
        $startLocal = CarbonImmutable::instance($booking->start_at_utc)
            ->setTimezone($timezone)
            ->format('H:i d/m/Y');
        $generatedAtLocal = CarbonImmutable::now('UTC')
            ->setTimezone($timezone)
            ->format('H:i d/m/Y');

        $pdf = Pdf::loadView('pdf.receipt', [
            'booking' => $booking,
            'paidDepositAmount' => $paidDepositAmount,
            'timezone' => $timezone,
            'startLocal' => $startLocal,
            'generatedAtLocal' => $generatedAtLocal,
        ]);

        // Store only on private 'local' disk (storage/app/private) to protect customer PII.
        Storage::disk('local')->put(
            "receipts/{$booking->booking_code}.pdf",
            $pdf->output()
        );
    }
}
