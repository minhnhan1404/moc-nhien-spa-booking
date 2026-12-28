<?php

namespace App\Http\Controllers;

use App\Actions\Booking\CreateBookingAction;
use App\Models\Business;
use App\Services\AvailabilityService;
use App\Services\VoucherService;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;

class BookingController extends Controller
{
    public function index(Request $request, AvailabilityService $availability, VoucherService $voucherService): Response
    {
        $business = Business::query()->firstOrFail();
        $timezone = $business->timezone ?: 'Asia/Ho_Chi_Minh';

        $services = $business->services()
            ->where('is_active', true)
            ->orderBy('id')
            ->get([
                'id',
                'name',
                'description',
                'duration_minutes',
                'buffer_before_minutes',
                'buffer_after_minutes',
                'price',
                'deposit_type',
                'deposit_value',
            ]);

        $staffProfiles = $business->staffProfiles()
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name', 'role_title', 'initials']);

        $dates = $availability->upcomingDates($timezone, 7);

        $dateKeys = array_column($dates, 'key');
        $requestedDate = (string) $request->query('date', '');
        $selectedDate = in_array($requestedDate, $dateKeys, true) ? $requestedDate : $dateKeys[0];

        $selectedService = $services->firstWhere('id', (int) $request->query('service_id')) ?? $services->first();
        $selectedStaff = $staffProfiles->firstWhere('id', (int) $request->query('staff_id')) ?? $staffProfiles->first();

        $slots = ($selectedService && $selectedStaff)
            ? $availability->getSlotsForDate($selectedDate, $timezone, $selectedService, $selectedStaff->id)
            : [];

        return Inertia::render('Booking/Home', [
            'business' => [
                'id' => $business->id,
                'name' => $business->name,
                'tagline' => $business->tagline,
                'timezone' => $timezone,
                'policy' => $business->policy_text,
            ],
            'services' => $services->map(fn ($svc) => [
                'id' => $svc->id,
                'name' => $svc->name,
                'desc' => $svc->description,
                'duration' => $svc->duration_minutes,
                'buffer_before' => $svc->buffer_before_minutes,
                'buffer' => $svc->buffer_after_minutes,
                'price' => $svc->price,
                'depositType' => $svc->deposit_type,
                'depositValue' => $svc->deposit_value,
            ])->values(),
            'staffProfiles' => $staffProfiles->map(fn ($st) => [
                'id' => $st->id,
                'name' => $st->name,
                'role' => $st->role_title,
                'initials' => $st->initials,
            ])->values(),
            'dates' => $dates,
            'selectedDate' => $selectedDate,
            'selectedServiceId' => $selectedService?->id,
            'selectedStaffId' => $selectedStaff?->id,
            'slots' => $slots,
            'availableVouchers' => $voucherService->availableForUser($business->id, $request->user()),
        ]);
    }

    public function store(Request $request, CreateBookingAction $action): RedirectResponse
    {
        $request->merge([
            'customer_phone' => PhoneNumber::clean($request->input('customer_phone')),
        ]);

        $validated = $request->validate([
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'staff_profile_id' => ['required', 'integer', 'exists:staff_profiles,id'],
            'start_at_utc' => ['required', 'date'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => PhoneNumber::rules(),
            'customer_email' => ['nullable', 'string', 'max:255', 'email:rfc', 'regex:/^[^@\s]+@[^@\s]+\.[^@\s]+$/'],
            'voucher_code' => ['nullable', 'string', 'max:40'],
        ], array_merge([
            'customer_name.required' => 'Vui lòng nhập họ tên.',
            'customer_email.string' => 'Email không hợp lệ.',
            'customer_email.max' => 'Email không được vượt quá 255 ký tự.',
            'customer_email.email' => 'Email không hợp lệ (VD: ten@domain.com).',
            'customer_email.regex' => 'Email không hợp lệ (cần có tên miền đầy đủ, VD: ten@domain.com).',
        ], PhoneNumber::messages('customer_phone')));

        $validated['user_id'] = $request->user()?->id;

        try {
            $booking = $action->execute($validated);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['voucher_code' => $e->getMessage()]);
        } catch (RuntimeException $e) {
            return back()->withErrors(['start_at_utc' => $e->getMessage()]);
        }

        $checkoutUrl = URL::temporarySignedRoute(
            'bookings.checkout',
            now('UTC')->addMinutes(CreateBookingAction::HOLD_MINUTES + 5),
            ['booking' => $booking->booking_code]
        );

        return redirect()->to($checkoutUrl)->with('booking', [
            'id' => $booking->id,
            'booking_code' => $booking->booking_code,
            'status' => $booking->status->value,
            'total_amount' => $booking->total_amount,
            'deposit_amount' => $booking->deposit_amount,
            'start_at_utc' => $booking->start_at_utc->toIso8601String(),
            'hold_expires_at' => $booking->hold_expires_at?->toIso8601String(),
        ]);
    }
}
