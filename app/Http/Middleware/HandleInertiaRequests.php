<?php

namespace App\Http\Middleware;

use App\Enums\MembershipTier;
use App\Models\Business;
use App\Models\BusinessHour;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * File Blade gốc (resources/views/app.blade.php).
     */
    protected $rootView = 'app';

    /**
     * Phiên bản asset giúp Inertia tự reload khi vừa build bản mới.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Dữ liệu dùng chung cho mọi React Page (đọc bằng usePage().props).
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $business = Business::query()->first(['id', 'name', 'timezone', 'address', 'phone', 'guide_before_booking', 'guide_after_booking']);
        $tier = $user?->membership_tier ?? MembershipTier::Member;

        $openingHours = null;
        if ($business !== null) {
            $openRows = BusinessHour::query()
                ->where('business_id', $business->id)
                ->where('is_open', true)
                ->orderBy('day_of_week')
                ->get(['open_time', 'close_time']);
            if ($openRows->isNotEmpty()) {
                $minOpen = substr((string) $openRows->min('open_time'), 0, 5);
                $maxClose = substr((string) $openRows->max('close_time'), 0, 5);
                $openingHours = "{$minOpen} – {$maxClose}";
            }
        }

        return [
            ...parent::share($request),
            'appName' => $business?->name ?? 'Mộc Nhiên Spa',
            'business' => [
                'name' => $business?->name ?? 'Mộc Nhiên Spa',
                'timezone' => $business?->timezone ?? 'Asia/Ho_Chi_Minh',
                'address' => $business?->address,
                'phone' => $business?->phone,
                'opening_hours' => $openingHours,
                'guide_before_booking' => $business?->guide_before_booking,
                'guide_after_booking' => $business?->guide_after_booking,
                'currency' => 'VND',
            ],
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role' => $user->role?->value,
                    'loyalty_points' => (int) ($user->loyalty_points ?? 0),
                    'membership_tier' => $tier->value,
                    'membership_tier_label' => $tier->label(),
                    'email_verified' => (bool) $user->email_verified_at,
                    'marketing_opt_in' => (bool) $user->marketing_opt_in,
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'warning' => fn () => $request->session()->get('warning'),
                'error' => fn () => $request->session()->get('error'),
                'booking' => fn () => $request->session()->get('booking'),
                'retry_after' => fn () => $request->session()->get('retry_after'),
            ],
        ];
    }
}
