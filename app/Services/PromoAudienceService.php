<?php

namespace App\Services;

use App\Enums\MembershipTier;
use App\Enums\UserRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class PromoAudienceService
{
    /**
     * Only verified customers who explicitly opted in to marketing emails.
     * Never includes owners, staff, unverified accounts, opt-outs, or guest booking emails.
     *
     * @return Builder<User>
     */
    public function eligibleQuery(int $inactiveDays = 14, ?MembershipTier $minTier = null): Builder
    {
        $query = User::query()
            ->where('role', UserRole::Customer->value)
            ->whereNotNull('email_verified_at')
            ->where('marketing_opt_in', true)
            ->whereNotNull('email')
            ->where('email', '!=', '');

        if ($inactiveDays > 0) {
            $cutoffUtc = CarbonImmutable::now('UTC')->subDays($inactiveDays);
            $query->where(function (Builder $sub) use ($cutoffUtc): void {
                $sub->whereNull('last_login_at_utc')
                    ->orWhere('last_login_at_utc', '<=', $cutoffUtc);
            });
        }

        if ($minTier !== null) {
            $allowedTiers = array_values(array_map(
                static fn (MembershipTier $tier): string => $tier->value,
                array_filter(
                    MembershipTier::cases(),
                    static fn (MembershipTier $tier): bool => $tier->rank() >= $minTier->rank()
                )
            ));
            $query->whereIn('membership_tier', $allowedTiers);
        }

        return $query;
    }
}
