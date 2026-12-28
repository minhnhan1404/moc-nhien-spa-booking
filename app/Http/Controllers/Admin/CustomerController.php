<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Enums\MembershipTier;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\LoyaltyPointLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        $business = Business::query()->first();
        $timezone = $business?->timezone ?: 'Asia/Ho_Chi_Minh';

        $search = trim((string) $request->query('q', ''));
        if (mb_strlen($search) > 64) {
            $search = mb_substr($search, 0, 64);
        }

        $allowedTiers = array_map(static fn (MembershipTier $t): string => $t->value, MembershipTier::cases());
        $requestedTier = (string) $request->query('tier', '');
        $tier = in_array($requestedTier, $allowedTiers, true) ? $requestedTier : '';

        $customers = User::query()
            ->where('role', UserRole::Customer->value)
            ->when($tier !== '', fn ($q) => $q->where('membership_tier', $tier))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($inner) use ($search): void {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->withCount('bookings')
            ->withCount([
                'bookings as completed_bookings_count' => fn ($q) => $q->where('status', BookingStatus::Completed->value),
            ])
            ->with([
                'loyaltyPointLogs' => fn ($q) => $q->latest('created_at_utc')->limit(20),
            ])
            ->orderByDesc('loyalty_points')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(function (User $customer) use ($timezone): array {
                $customerTier = $customer->membership_tier ?? MembershipTier::Member;

                return [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'email' => $customer->email,
                    'phone' => $customer->phone ?? '—',
                    'loyalty_points' => (int) ($customer->loyalty_points ?? 0),
                    'membership_tier' => $customerTier->value,
                    'membership_tier_label' => $customerTier->label(),
                    'bookings_count' => (int) ($customer->bookings_count ?? 0),
                    'completed_bookings_count' => (int) ($customer->completed_bookings_count ?? 0),
                    'loyalty_logs' => $customer->loyaltyPointLogs->map(fn (LoyaltyPointLog $log): array => [
                        'id' => $log->id,
                        'event_type' => $log->event_type,
                        'points_delta' => $log->points_delta,
                        'balance_after' => $log->balance_after,
                        'note' => $log->note,
                        'created_at_local' => CarbonImmutable::instance($log->created_at_utc)
                            ->setTimezone($timezone)
                            ->format('H:i d/m/Y'),
                    ])->values()->all(),
                ];
            });

        return Inertia::render('Admin/Customers/Index', [
            'customers' => $customers,
            'filters' => [
                'q' => $search,
                'tier' => $tier,
            ],
            'tierOptions' => array_map(
                static fn (MembershipTier $t): array => ['value' => $t->value, 'label' => $t->label()],
                MembershipTier::cases()
            ),
            'timezone' => $timezone,
        ]);
    }
}
