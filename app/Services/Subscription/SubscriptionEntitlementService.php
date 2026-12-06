<?php

namespace App\Services\Subscription;

use App\Enums\AccountStatus;
use App\Enums\SubscriptionStatus;
use App\Models\User;
use App\Models\UserSubscription;
use Carbon\CarbonInterface;

class SubscriptionEntitlementService
{
    public function userHasPremiumAccess(?User $user, ?CarbonInterface $at = null): bool
    {
        if (! $user || $user->status === AccountStatus::Suspended) {
            return false;
        }

        return $this->activeSubscriptionFor($user, $at) !== null;
    }

    public function activeSubscriptionFor(User $user, ?CarbonInterface $at = null): ?UserSubscription
    {
        $moment = ($at ?? now())->utc();

        return UserSubscription::query()
            ->where('user_id', $user->id)
            ->where('status', SubscriptionStatus::Active->value)
            ->where('starts_at', '<=', $moment)
            ->where('ends_at', '>', $moment)
            ->with('plan')
            ->orderByDesc('ends_at')
            ->first();
    }

    public function assertPremiumAccess(?User $user): void
    {
        if (! $this->userHasPremiumAccess($user)) {
            abort(403, 'Active premium subscription required.');
        }
    }
}
