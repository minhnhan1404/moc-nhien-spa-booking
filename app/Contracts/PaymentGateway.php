<?php

namespace App\Contracts;

use App\Models\Booking;

interface PaymentGateway
{
    /**
     * Charge deposit for a booking using server-computed amount.
     *
     * @return array{provider: string, gateway_ref: string, paid_at_utc: \Carbon\CarbonImmutable, meta: array<string, mixed>}
     */
    public function chargeDeposit(Booking $booking, int $amount, string $idempotencyKey): array;
}
