<?php

namespace App\Http\Controllers;

use App\Actions\Payment\PayBookingDepositAction;
use App\Models\Booking;
use App\Models\CancellationPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class BookingCheckoutController extends Controller
{
    public function show(Booking $booking): Response
    {
        $booking->load(['business', 'service', 'staffProfile']);

        $policy = CancellationPolicy::query()
            ->where('business_id', $booking->business_id)
            ->where('is_default', true)
            ->first();

        $expiresAt = $booking->hold_expires_at && $booking->hold_expires_at->isFuture()
            ? $booking->hold_expires_at->copy()->addMinutes(5)
            : now('UTC')->addMinutes(15);

        $payUrl = URL::temporarySignedRoute(
            'bookings.pay',
            $expiresAt,
            ['booking' => $booking->booking_code]
        );

        $latestPayment = $booking->payments()->latest('id')->first();

        return Inertia::render('Booking/Checkout', [
            'booking' => [
                'booking_code' => $booking->booking_code,
                'status' => $booking->status->value,
                'customer_name' => $booking->customer_name,
                'customer_phone' => $booking->customer_phone,
                'customer_email' => $booking->customer_email,
                'start_at_utc' => $booking->start_at_utc->toIso8601String(),
                'end_at_utc' => $booking->end_at_utc->toIso8601String(),
                'hold_expires_at' => $booking->hold_expires_at?->toIso8601String(),
                'total_amount' => $booking->total_amount,
                'deposit_amount' => $booking->deposit_amount,
                'business_name' => $booking->business->name,
                'business_timezone' => $booking->business->timezone,
                'service_name' => $booking->service->name,
                'duration_minutes' => $booking->service->duration_minutes,
                'staff_name' => $booking->staffProfile->name,
            ],
            'policy' => $policy ? [
                'name' => $policy->name,
                'full_refund_hours_before' => $policy->full_refund_hours_before,
                'full_refund_percent' => $policy->full_refund_percent,
                'partial_refund_hours_before' => $policy->partial_refund_hours_before,
                'partial_refund_percent' => $policy->partial_refund_percent,
                'late_cancel_refund_percent' => $policy->late_cancel_refund_percent,
                'max_reschedules' => $policy->max_reschedules,
                'reschedule_hours_before' => $policy->reschedule_hours_before,
            ] : null,
            'payment' => $latestPayment ? [
                'provider' => $latestPayment->provider,
                'gateway_ref' => $latestPayment->gateway_ref,
                'amount' => $latestPayment->amount,
                'status' => $latestPayment->status->value,
                'paid_at_utc' => $latestPayment->paid_at_utc?->toIso8601String(),
            ] : null,
            'payUrl' => $payUrl,
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function pay(Request $request, Booking $booking, PayBookingDepositAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:128'],
        ]);

        try {
            $payment = $action->execute($booking->booking_code, $validated['idempotency_key']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }

        $checkoutUrl = URL::temporarySignedRoute(
            'bookings.checkout',
            now('UTC')->addMinutes(30),
            ['booking' => $booking->booking_code]
        );

        return redirect()->to($checkoutUrl)->with('success', "Đã thanh toán cọc thành công ({$payment->gateway_ref}).");
    }
}
