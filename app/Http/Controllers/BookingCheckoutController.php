<?php

namespace App\Http\Controllers;

use App\Actions\Booking\CancelBookingAction;
use App\Actions\Booking\RescheduleBookingAction;
use App\Actions\Payment\PayBookingDepositAction;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Booking;
use App\Models\CancellationPolicy;
use App\Services\AvailabilityService;
use App\Services\CancellationPolicyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class BookingCheckoutController extends Controller
{
    public function show(
        Booking $booking,
        CancellationPolicyService $policyService,
        AvailabilityService $availability,
    ): Response {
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

        $cancelUrl = URL::temporarySignedRoute(
            'bookings.cancel',
            now('UTC')->addMinutes(30),
            ['booking' => $booking->booking_code]
        );

        $rescheduleUrl = URL::temporarySignedRoute(
            'bookings.reschedule',
            now('UTC')->addMinutes(30),
            ['booking' => $booking->booking_code]
        );

        $rescheduleSlotsUrl = URL::temporarySignedRoute(
            'bookings.reschedule-slots',
            now('UTC')->addMinutes(30),
            ['booking' => $booking->booking_code]
        );

        $paidDepositAmount = (int) $booking->payments()
            ->where('type', PaymentType::Deposit->value)
            ->where('status', PaymentStatus::Succeeded->value)
            ->sum('amount');

        $refundedAmount = (int) $booking->payments()
            ->where('type', PaymentType::Refund->value)
            ->where('status', PaymentStatus::Succeeded->value)
            ->sum('amount');

        $latestPayment = $booking->payments()
            ->where('type', PaymentType::Deposit->value)
            ->latest('id')
            ->first();

        $canCancel = in_array($booking->status, [BookingStatus::PendingPayment, BookingStatus::Confirmed], true);
        $cancellationPreview = $canCancel
            ? $policyService->evaluate($booking, max(0, $paidDepositAmount - $refundedAmount))
            : null;

        $reschedulePreview = $booking->status === BookingStatus::Confirmed
            ? $policyService->evaluateReschedule($booking)
            : null;

        $timezone = $booking->business->timezone ?: 'Asia/Ho_Chi_Minh';
        $rescheduleDates = ($reschedulePreview['allowed'] ?? false)
            ? $availability->upcomingDates($timezone, 7)
            : [];
        $rescheduleStaffProfiles = ($reschedulePreview['allowed'] ?? false)
            ? $booking->business->staffProfiles()
                ->where('is_active', true)
                ->orderBy('id')
                ->get(['id', 'name', 'role_title', 'initials'])
                ->map(fn ($st) => [
                    'id' => $st->id,
                    'name' => $st->name,
                    'role' => $st->role_title,
                    'initials' => $st->initials,
                ])->values()->all()
            : [];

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
                'subtotal_amount' => $booking->subtotal_amount ?? $booking->total_amount,
                'discount_amount' => (int) ($booking->discount_amount ?? 0),
                'voucher_code' => $booking->voucher_code,
                'total_amount' => $booking->total_amount,
                'deposit_amount' => $booking->deposit_amount,
                'business_name' => $booking->business->name,
                'business_timezone' => $timezone,
                'service_name' => $booking->service->name,
                'duration_minutes' => $booking->service->duration_minutes,
                'staff_profile_id' => $booking->staff_profile_id,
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
            'paidDepositAmount' => $paidDepositAmount,
            'refundedAmount' => $refundedAmount,
            'cancellationPreview' => $cancellationPreview,
            'reschedulePreview' => $reschedulePreview,
            'rescheduleDates' => $rescheduleDates,
            'rescheduleStaffProfiles' => $rescheduleStaffProfiles,
            'payUrl' => $payUrl,
            'cancelUrl' => $cancelUrl,
            'rescheduleUrl' => $rescheduleUrl,
            'rescheduleSlotsUrl' => $rescheduleSlotsUrl,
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

    public function cancel(Request $request, Booking $booking, CancelBookingAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $result = $action->execute($booking->booking_code, $validated['reason'] ?? null);
        } catch (RuntimeException $e) {
            return back()->withErrors(['cancellation' => $e->getMessage()]);
        }

        $checkoutUrl = URL::temporarySignedRoute(
            'bookings.checkout',
            now('UTC')->addMinutes(30),
            ['booking' => $booking->booking_code]
        );

        $refundFormatted = number_format($result['refund_amount'], 0, ',', '.');
        $message = $result['refund_amount'] > 0
            ? "Đã hủy lịch hẹn. Số tiền hoàn cọc: {$refundFormatted}đ ({$result['refund_percent']}%)."
            : 'Đã hủy lịch hẹn thành công (không phát sinh hoàn cọc).';

        return redirect()->to($checkoutUrl)->with('success', $message);
    }

    public function rescheduleSlots(
        Request $request,
        Booking $booking,
        AvailabilityService $availability,
    ): JsonResponse {
        abort_unless($request->hasValidSignatureWhileIgnoring(['date', 'staff_id']), 403);

        $booking->load(['business', 'service']);
        $timezone = $booking->business->timezone ?: 'Asia/Ho_Chi_Minh';
        $dates = array_column($availability->upcomingDates($timezone, 7), 'key');

        $requestedDate = (string) $request->query('date', '');
        $selectedDate = in_array($requestedDate, $dates, true) ? $requestedDate : $dates[0];

        $staffId = (int) $request->query('staff_id', $booking->staff_profile_id);
        $validStaff = $booking->business->staffProfiles()
            ->where('is_active', true)
            ->whereKey($staffId)
            ->exists();
        $resolvedStaffId = $validStaff ? $staffId : $booking->staff_profile_id;

        $slots = $availability->getSlotsForDate(
            $selectedDate,
            $timezone,
            $booking->service,
            $resolvedStaffId,
            $booking->id
        );

        return response()->json([
            'date' => $selectedDate,
            'staff_id' => $resolvedStaffId,
            'slots' => $slots,
        ]);
    }

    public function reschedule(
        Request $request,
        Booking $booking,
        RescheduleBookingAction $action,
    ): RedirectResponse {
        $validated = $request->validate([
            'staff_profile_id' => ['required', 'integer', 'exists:staff_profiles,id'],
            'start_at_utc' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [
            'staff_profile_id.required' => 'Vui lòng chọn chuyên viên.',
            'start_at_utc.required' => 'Vui lòng chọn khung giờ mới.',
        ]);

        try {
            $action->execute(
                $booking->booking_code,
                (int) $validated['staff_profile_id'],
                $validated['start_at_utc'],
                $validated['reason'] ?? null
            );
        } catch (RuntimeException $e) {
            return back()->withErrors(['reschedule' => $e->getMessage()]);
        }

        $checkoutUrl = URL::temporarySignedRoute(
            'bookings.checkout',
            now('UTC')->addMinutes(30),
            ['booking' => $booking->booking_code]
        );

        return redirect()->to($checkoutUrl)->with('success', 'Đã đổi lịch hẹn thành công.');
    }
}
