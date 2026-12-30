<?php

namespace App\Http\Controllers\Customer;

use App\Enums\BookingStatus;
use App\Enums\MembershipTier;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Business;
use App\Models\LoyaltyPointLog;
use App\Services\VoucherService;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function show(Request $request, VoucherService $voucherService): Response
    {
        $user = $request->user();
        $tier = $user->membership_tier ?? MembershipTier::Member;
        $nextTier = $tier->nextTier();
        $points = (int) ($user->loyalty_points ?? 0);
        $business = Business::query()->first();
        $timezone = $business?->timezone ?: 'Asia/Ho_Chi_Minh';

        $totalBookings = Booking::query()->where('user_id', $user->id)->count();
        $upcomingBookings = Booking::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [BookingStatus::PendingPayment->value, BookingStatus::Confirmed->value])
            ->where('start_at_utc', '>=', CarbonImmutable::now('UTC'))
            ->count();

        $loyaltyLogs = LoyaltyPointLog::query()
            ->where('user_id', $user->id)
            ->latest('created_at_utc')
            ->limit(10)
            ->get()
            ->map(fn (LoyaltyPointLog $log): array => [
                'id' => $log->id,
                'event_type' => $log->event_type,
                'points_delta' => $log->points_delta,
                'balance_after' => $log->balance_after,
                'note' => $log->note,
                'created_at_local' => CarbonImmutable::instance($log->created_at_utc)
                    ->setTimezone($timezone)
                    ->format('H:i d/m/Y'),
            ])->values()->all();

        $availableVouchers = $business
            ? $voucherService->availableForUser($business->id, $user)
            : [];

        return Inertia::render('Customer/Profile', [
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone ?? '',
                'loyalty_points' => $points,
                'membership_tier' => $tier->value,
                'membership_tier_label' => $tier->label(),
                'marketing_opt_in' => (bool) $user->marketing_opt_in,
                'current_threshold' => $tier->thresholdPoints(),
                'next_tier_label' => $nextTier?->label(),
                'next_tier_threshold' => $nextTier?->thresholdPoints(),
            ],
            'stats' => [
                'total_bookings' => $totalBookings,
                'upcoming_bookings' => $upcomingBookings,
            ],
            'loyaltyLogs' => $loyaltyLogs,
            'availableVouchers' => $availableVouchers,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $request->merge([
            'phone' => PhoneNumber::clean($request->input('phone')),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => PhoneNumber::rules(),
            'marketing_opt_in' => ['sometimes', 'boolean'],
        ], array_merge([
            'name.required' => 'Vui lòng nhập họ tên.',
            'email.required' => 'Vui lòng nhập email.',
            'email.email' => 'Email không hợp lệ.',
            'email.unique' => 'Email này đã được sử dụng bởi tài khoản khác.',
        ], PhoneNumber::messages('phone')));

        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->phone = $validated['phone'];

        if (array_key_exists('marketing_opt_in', $validated)) {
            $newOptIn = (bool) $validated['marketing_opt_in'];
            if ($newOptIn !== (bool) $user->marketing_opt_in) {
                $nowUtc = now('UTC');
                $user->marketing_opt_in = $newOptIn;
                if ($newOptIn) {
                    $user->marketing_opt_in_at_utc = $nowUtc;
                } else {
                    $user->marketing_unsubscribed_at_utc = $nowUtc;
                }
            }
        }

        $user->save();

        return back()->with('success', 'Đã cập nhật thông tin cá nhân.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'confirmed', 'min:8'],
        ], [
            'current_password.required' => 'Vui lòng nhập mật khẩu hiện tại.',
            'current_password.current_password' => 'Mật khẩu hiện tại không chính xác.',
            'password.required' => 'Vui lòng nhập mật khẩu mới.',
            'password.confirmed' => 'Xác nhận mật khẩu mới không khớp.',
            'password.min' => 'Mật khẩu mới phải có ít nhất 8 ký tự.',
        ]);

        $request->user()->update([
            'password' => $validated['password'],
        ]);

        $request->session()->regenerate();

        return back()->with('success', 'Đã đổi mật khẩu thành công.');
    }
}
