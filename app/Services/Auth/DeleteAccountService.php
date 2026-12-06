<?php

namespace App\Services\Auth;

use App\Enums\SubscriptionStatus;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\AuditLogService;
use App\Services\Subscription\SubscriptionEntitlementService;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeleteAccountService
{
    public function __construct(
        private readonly SubscriptionEntitlementService $entitlements,
        private readonly SubscriptionService $subscriptions,
        private readonly AuditLogService $auditLogs,
    ) {}

    public function delete(User $user, Request $request): void
    {
        DB::transaction(function () use ($user, $request) {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $cancelledIds = [];

            $activeSubscription = $this->entitlements->activeSubscriptionFor($lockedUser);
            if ($activeSubscription) {
                $this->subscriptions->cancel($activeSubscription, $lockedUser, $request, 'account_deleted');
                $cancelledIds[] = $activeSubscription->id;
            }

            UserSubscription::query()
                ->where('user_id', $lockedUser->id)
                ->whereIn('status', [
                    SubscriptionStatus::Active->value,
                    SubscriptionStatus::Scheduled->value,
                ])
                ->when($cancelledIds !== [], fn ($query) => $query->whereNotIn('id', $cancelledIds))
                ->lockForUpdate()
                ->get()
                ->each(function (UserSubscription $subscription) use ($lockedUser, $request, &$cancelledIds) {
                    $this->subscriptions->cancel($subscription, $lockedUser, $request, 'account_deleted');
                    $cancelledIds[] = $subscription->id;
                });

            $lockedUser->tokens()->delete();
            $lockedUser->delete();

            $this->auditLogs->record($lockedUser, 'auth.account_deleted', $lockedUser, [
                'cancelled_subscription_ids' => $cancelledIds,
            ], $request);
        });
    }
}
