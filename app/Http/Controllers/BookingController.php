<?php

namespace App\Http\Controllers;

use App\Actions\Booking\CreateBookingAction;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Business;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class BookingController extends Controller
{
    private const BASE_TIMES = [
        '08:30', '09:30', '10:30', '11:30',
        '13:30', '14:00', '15:00', '16:00', '17:00', '18:30',
    ];

    public function index(Request $request): Response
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

        $nowLocal = CarbonImmutable::now($timezone);
        $dates = collect(range(0, 6))->map(function (int $offset) use ($nowLocal): array {
            $d = $nowLocal->addDays($offset);
            $dowMap = [1 => 'T2', 2 => 'T3', 3 => 'T4', 4 => 'T5', 5 => 'T6', 6 => 'T7', 7 => 'CN'];
            $labelMap = [1 => 'Thứ 2', 2 => 'Thứ 3', 3 => 'Thứ 4', 4 => 'Thứ 5', 5 => 'Thứ 6', 6 => 'Thứ 7', 7 => 'Chủ nhật'];

            return [
                'key' => $d->toDateString(),
                'dow' => $dowMap[$d->dayOfWeekIso],
                'day' => $d->format('d/m'),
                'label' => $offset === 0 ? 'Hôm nay' : $labelMap[$d->dayOfWeekIso],
            ];
        })->all();

        $dateKeys = array_column($dates, 'key');
        $requestedDate = (string) $request->query('date', '');
        $selectedDate = in_array($requestedDate, $dateKeys, true) ? $requestedDate : $dateKeys[0];

        $selectedService = $services->firstWhere('id', (int) $request->query('service_id')) ?? $services->first();
        $selectedStaff = $staffProfiles->firstWhere('id', (int) $request->query('staff_id')) ?? $staffProfiles->first();

        $slots = ($selectedService && $selectedStaff)
            ? $this->buildSlots($selectedDate, $timezone, $selectedService, $selectedStaff->id)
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

    private function buildSlots(string $dateKey, string $timezone, object $service, int $staffId): array
    {
        $dayStartUtc = CarbonImmutable::parse($dateKey . ' 00:00:00', $timezone)->utc();
        $dayEndUtc = $dayStartUtc->addDay();
        $nowUtc = CarbonImmutable::now('UTC');

        $bookings = Booking::query()
            ->where('staff_profile_id', $staffId)
            ->where(function ($query) use ($nowUtc): void {
                $query->where('status', BookingStatus::Confirmed->value)
                    ->orWhere(function ($pending) use ($nowUtc): void {
                        $pending->where('status', BookingStatus::PendingPayment->value)
                            ->where('hold_expires_at', '>', $nowUtc);
                    });
            })
            ->where('start_at_utc', '<', $dayEndUtc)
            ->where('end_at_utc', '>', $dayStartUtc)
            ->get(['start_at_utc', 'end_at_utc', 'status']);

        $slots = [];
        foreach (self::BASE_TIMES as $time) {
            $slotStartLocal = CarbonImmutable::parse($dateKey . ' ' . $time, $timezone);
            $slotStartUtc = $slotStartLocal->utc();
            $checkStartUtc = $slotStartUtc->subMinutes($service->buffer_before_minutes);
            $slotEndUtc = $slotStartUtc->addMinutes($service->duration_minutes + $service->buffer_after_minutes);

            $status = 'available';
            foreach ($bookings as $booking) {
                if ($booking->start_at_utc->lt($slotEndUtc) && $booking->end_at_utc->gt($checkStartUtc)) {
                    if ($booking->status === BookingStatus::Confirmed) {
                        $status = 'booked';
                        break;
                    }
                    $status = 'held';
                }
            }

            $slots[] = [
                'time' => $time,
                'utc' => $slotStartUtc->format('H:i'),
                'start_at_utc' => $slotStartUtc->toIso8601String(),
                'status' => $status,
            ];
        }

        return $slots;
    }
}
