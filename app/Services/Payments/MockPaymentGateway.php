<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

// shortcut: Mock payment driver cho P4-02, thay bang PayOS/VNPay sandbox sau
class MockPaymentGateway implements PaymentGateway
{
    public function chargeDeposit(Booking $booking, int $amount, string $idempotencyKey): array
    {
        return [
            'provider' => 'mock',
            'gateway_ref' => 'MOCK-' . Str::upper(Str::random(10)),
            'paid_at_utc' => CarbonImmutable::now('UTC'),
            'meta' => [
                'driver' => 'mock',
                'booking_code' => $booking->booking_code,
                'charged_amount' => $amount,
                'idempotency_key' => $idempotencyKey,
            ],
        ];
    }
}
