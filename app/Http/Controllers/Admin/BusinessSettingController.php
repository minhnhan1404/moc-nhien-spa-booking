<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Business;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BusinessSettingController extends Controller
{
    public function show(Request $request): Response
    {
        $business = Business::query()->firstOrFail();

        return Inertia::render('Admin/Settings/Index', [
            'settings' => [
                'name' => $business->name,
                'tagline' => $business->tagline ?? '',
                'address' => $business->address ?? '',
                'phone' => $business->phone ?? '',
                'timezone' => $business->timezone ?: 'Asia/Ho_Chi_Minh',
                'policy_text' => $business->policy_text ?? '',
                'booking_advance_days' => (int) ($business->booking_advance_days ?: 14),
                'slot_interval_minutes' => (int) ($business->slot_interval_minutes ?: 30),
                'hold_minutes' => (int) ($business->hold_minutes ?: 15),
                'max_bookings_per_staff_slot' => (int) ($business->max_bookings_per_staff_slot ?: 1),
                'allow_staff_selection' => (bool) $business->allow_staff_selection,
                'guide_before_booking' => $business->guide_before_booking ?? '',
                'guide_after_booking' => $business->guide_after_booking ?? '',
            ],
            'canManage' => $request->user()?->role === UserRole::Owner,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $business = Business::query()->firstOrFail();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'tagline' => ['nullable', 'string', 'max:200'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s().]{6,30}$/'],
            'timezone' => ['required', 'timezone'],
            'policy_text' => ['nullable', 'string', 'max:1000'],
            'booking_advance_days' => ['required', 'integer', 'min:1', 'max:90'],
            'slot_interval_minutes' => ['required', 'integer', 'min:15', 'max:120'],
            'hold_minutes' => ['required', 'integer', 'min:5', 'max:60'],
            'max_bookings_per_staff_slot' => ['required', 'integer', 'min:1', 'max:10'],
            'allow_staff_selection' => ['required', 'boolean'],
            'guide_before_booking' => ['nullable', 'string', 'max:2000'],
            'guide_after_booking' => ['nullable', 'string', 'max:2000'],
        ], [
            'name.required' => 'Vui lòng nhập tên cửa hàng.',
            'phone.regex' => 'Số điện thoại hotline không hợp lệ.',
            'timezone.timezone' => 'Múi giờ không hợp lệ.',
            'booking_advance_days.min' => 'Số ngày đặt trước tối thiểu là 1.',
            'booking_advance_days.max' => 'Số ngày đặt trước tối đa là 90.',
            'hold_minutes.min' => 'Thời gian giữ chỗ tối thiểu 5 phút.',
            'hold_minutes.max' => 'Thời gian giữ chỗ tối đa 60 phút.',
        ]);

        $business->update($validated);

        return back()->with('success', 'Đã lưu cấu hình cửa hàng và quy trình đặt lịch.');
    }
}
