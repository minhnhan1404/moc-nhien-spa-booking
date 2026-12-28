<?php

namespace App\Http\Controllers;

use App\Actions\Booking\CreateBookingAction;
use App\Models\Business;
use App\Services\AvailabilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class BookingController extends Controller
{
    public function index(Request $request, AvailabilityService $availability): Response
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
        ]);
    }

    public function store(Request $request, CreateBookingAction $action): RedirectResponse
    {
        $rawPhone = $request->input('customer_phone');
        if (is_string($rawPhone) && mb_strlen($rawPhone) <= 32) {
            $request->merge([
                'customer_phone' => preg_replace('/[\s.\-()]+/', '', trim($rawPhone)),
            ]);
        }

        $validated = $request->validate([
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'staff_profile_id' => ['required', 'integer', 'exists:staff_profiles,id'],
            'start_at_utc' => ['required', 'date'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => ['required', 'string', 'max:32', 'regex:/^(0|\+84)[1-9][0-9]{8,9}$/'],
            'customer_email' => ['nullable', 'string', 'max:255', 'email:rfc', 'regex:/^[^@\s]+@[^@\s]+\.[^@\s]+$/'],
        ], [
            'customer_name.required' => 'Vui lòng nhập họ tên.',
            'customer_phone.required' => 'Vui lòng nhập số điện thoại.',
            'customer_phone.string' => 'Số điện thoại không hợp lệ.',
            'customer_phone.max' => 'Số điện thoại không được vượt quá 32 ký tự.',
            'customer_phone.regex' => 'Số điện thoại không đúng định dạng Việt Nam (VD: 0901234567 hoặc +84901234567).',
            'customer_email.string' => 'Email không hợp lệ.',
            'customer_email.max' => 'Email không được vượt quá 255 ký tự.',
            'customer_email.email' => 'Email không hợp lệ (VD: ten@domain.com).',
            'customer_email.regex' => 'Email không hợp lệ (cần có tên miền đầy đủ, VD: ten@domain.com).',
        ]);

        try {
            $booking = $action->execute($validated);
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
