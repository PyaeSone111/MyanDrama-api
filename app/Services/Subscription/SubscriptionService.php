<?php

namespace App\Services\Subscription;

use App\Enums\SubscriptionStatus;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\AuditLogService;
use App\Support\CalendarMonths;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionService
{
    public function __construct(
        private readonly AuditLogService $auditLogs,
        private readonly SubscriptionEntitlementService $entitlements,
    ) {}

    /**
     * @param  array{
     *     subscription_plan_id:int,
     *     starts_at?:string|null,
     *     activate_immediately?:bool,
     *     payment_method?:string|null,
     *     payment_reference?:string|null,
     *     amount?:numeric|null,
     *     currency?:string|null,
     *     internal_remarks?:string|null,
     *     replace_active?:bool
     * }  $data
     */
    public function assign(User $user, array $data, User $actor, Request $request): UserSubscription
    {
        return DB::transaction(function () use ($user, $data, $actor, $request) {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $plan = SubscriptionPlan::query()->whereKey($data['subscription_plan_id'])->lockForUpdate()->firstOrFail();

            if (! $plan->is_active) {
                throw ValidationException::withMessages([
                    'subscription_plan_id' => ['The selected subscription plan is inactive.'],
                ]);
            }

            $startsAt = isset($data['starts_at'])
                ? Carbon::parse($data['starts_at'])->utc()
                : now()->utc();

            $activateImmediately = (bool) ($data['activate_immediately'] ?? true);
            $status = ($activateImmediately && $startsAt->lte(now()))
                ? SubscriptionStatus::Active
                : SubscriptionStatus::Scheduled;

            if ($status === SubscriptionStatus::Active) {
                $this->preventOrReplaceOverlaps(
                    $lockedUser,
                    $actor,
                    $request,
                    (bool) ($data['replace_active'] ?? true),
                );
            }

            $endsAt = isset($data['ends_at'])
                ? Carbon::parse($data['ends_at'])->utc()
                : CalendarMonths::add($startsAt, (int) $plan->duration_months);

            if ($endsAt->lte($startsAt)) {
                throw ValidationException::withMessages([
                    'ends_at' => ['Expiration must be after the subscription start date.'],
                ]);
            }

            $subscription = UserSubscription::query()->create([
                'user_id' => $lockedUser->id,
                'subscription_plan_id' => $plan->id,
                'assigned_by' => $actor->id,
                'status' => $status,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'activated_at' => $status === SubscriptionStatus::Active ? now() : null,
                'payment_method' => $data['payment_method'] ?? null,
                'payment_reference' => $data['payment_reference'] ?? null,
                'internal_remarks' => $data['internal_remarks'] ?? null,
            ]);

            $this->recordPaymentIfPresent($subscription, $lockedUser, $actor, $data);

            $this->auditLogs->record($actor, 'subscription.assigned', $subscription, [
                'user_id' => $lockedUser->id,
                'plan_id' => $plan->id,
                'status' => $status->value,
                'starts_at' => $startsAt->toIso8601String(),
                'ends_at' => $endsAt->toIso8601String(),
            ], $request);

            return $subscription->load(['plan', 'payments', 'assignedBy']);
        });
    }

    /**
     * Renew / add duration from current ends_at (leftover preserved).
     * Always creates a new history row; cancels the previous active/scheduled row.
     *
     * @param  array<string, mixed>  $data
     */
    public function renew(UserSubscription $subscription, array $data, User $actor, Request $request): UserSubscription
    {
        return DB::transaction(function () use ($subscription, $data, $actor, $request) {
            $locked = UserSubscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            $plan = $this->resolvePlan($locked, $data);

            $months = (int) ($data['duration_months'] ?? $plan->duration_months);
            $wasActive = $locked->isCurrentlyActive()
                || ($locked->status === SubscriptionStatus::Active && $locked->ends_at->gt(now()));

            if ($wasActive) {
                $startsAt = isset($data['starts_at'])
                    ? Carbon::parse($data['starts_at'])->utc()
                    : now()->utc();
                $endsAt = CalendarMonths::add($locked->ends_at->copy()->utc(), $months);
            } else {
                $startsAt = isset($data['starts_at'])
                    ? Carbon::parse($data['starts_at'])->utc()
                    : now()->utc();
                $endsAt = CalendarMonths::add($startsAt, $months);
            }

            $this->markCancelledForHistory($locked, $actor, $request, $data['internal_remarks'] ?? null);

            $replacement = $this->assign($locked->user, [
                'subscription_plan_id' => $plan->id,
                'starts_at' => $startsAt->toIso8601String(),
                'ends_at' => $endsAt->toIso8601String(),
                'activate_immediately' => true,
                'payment_method' => $data['payment_method'] ?? null,
                'payment_reference' => $data['payment_reference'] ?? null,
                'amount' => $data['amount'] ?? null,
                'currency' => $data['currency'] ?? null,
                'internal_remarks' => $data['internal_remarks'] ?? null,
                'replace_active' => true,
            ], $actor, $request);

            $this->auditLogs->record($actor, 'subscription.renewed', $replacement, [
                'previous_subscription_id' => $locked->id,
                'plan_id' => $plan->id,
                'months' => $months,
                'ends_at' => $endsAt->toIso8601String(),
            ], $request);

            return $replacement;
        });
    }

    /**
     * Change plan: keep original starts_at, recalculate ends_at from that start + new plan months.
     * Previous row is cancelled (dates preserved) for history.
     *
     * @param  array<string, mixed>  $data
     */
    public function change(
        UserSubscription $subscription,
        SubscriptionPlan $plan,
        array $data,
        User $actor,
        Request $request,
    ): UserSubscription {
        return DB::transaction(function () use ($subscription, $plan, $data, $actor, $request) {
            $locked = UserSubscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();

            if (! $plan->is_active) {
                throw ValidationException::withMessages([
                    'subscription_plan_id' => ['The selected subscription plan is inactive.'],
                ]);
            }

            if (! in_array($locked->status, [SubscriptionStatus::Active, SubscriptionStatus::Scheduled], true)) {
                throw ValidationException::withMessages([
                    'subscription' => ['Only active or scheduled subscriptions can be changed.'],
                ]);
            }

            $startsAt = $locked->starts_at->copy()->utc();
            $endsAt = CalendarMonths::add($startsAt, (int) $plan->duration_months);

            if ($endsAt->lte(now())) {
                throw ValidationException::withMessages([
                    'subscription_plan_id' => [
                        'Changing to this plan from the original start date would already be expired. Use Renew instead.',
                    ],
                ]);
            }

            $this->markCancelledForHistory($locked, $actor, $request, $data['internal_remarks'] ?? null);

            $replacement = $this->assign($locked->user, [
                'subscription_plan_id' => $plan->id,
                'starts_at' => $startsAt->toIso8601String(),
                'ends_at' => $endsAt->toIso8601String(),
                'activate_immediately' => true,
                'payment_method' => $data['payment_method'] ?? null,
                'payment_reference' => $data['payment_reference'] ?? null,
                'amount' => $data['amount'] ?? null,
                'currency' => $data['currency'] ?? null,
                'internal_remarks' => $data['internal_remarks'] ?? null,
                'replace_active' => true,
            ], $actor, $request);

            $this->auditLogs->record($actor, 'subscription.changed', $replacement, [
                'previous_subscription_id' => $locked->id,
                'plan_id' => $plan->id,
                'starts_at' => $startsAt->toIso8601String(),
                'ends_at' => $endsAt->toIso8601String(),
            ], $request);

            return $replacement;
        });
    }

    /**
     * @deprecated Use change() — kept for API compatibility.
     *
     * @param  array<string, mixed>  $data
     */
    public function upgrade(
        UserSubscription $subscription,
        SubscriptionPlan $plan,
        array $data,
        User $actor,
        Request $request,
    ): UserSubscription {
        return $this->change($subscription, $plan, $data, $actor, $request);
    }

    /**
     * Extend by months from current ends_at; creates history row.
     *
     * @param  array<string, mixed>  $data
     */
    public function extend(UserSubscription $subscription, array $data, User $actor, Request $request): UserSubscription
    {
        if (! isset($data['subscription_plan_id'])) {
            $data['subscription_plan_id'] = $subscription->subscription_plan_id;
        }

        return $this->renew($subscription, $data, $actor, $request);
    }

    public function cancel(UserSubscription $subscription, User $actor, Request $request, ?string $remarks = null): UserSubscription
    {
        return DB::transaction(function () use ($subscription, $actor, $request, $remarks) {
            $locked = UserSubscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, [SubscriptionStatus::Cancelled, SubscriptionStatus::Revoked, SubscriptionStatus::Expired], true)) {
                throw ValidationException::withMessages([
                    'subscription' => ['This subscription cannot be cancelled.'],
                ]);
            }

            $locked->forceFill([
                'status' => SubscriptionStatus::Cancelled,
                'cancelled_at' => now(),
                'internal_remarks' => $remarks ?? $locked->internal_remarks,
            ])->save();

            $this->auditLogs->record($actor, 'subscription.cancelled', $locked, [], $request);

            return $locked->fresh()->load(['plan', 'payments', 'assignedBy']);
        });
    }

    public function revoke(UserSubscription $subscription, User $actor, Request $request, ?string $remarks = null): UserSubscription
    {
        return DB::transaction(function () use ($subscription, $actor, $request, $remarks) {
            $locked = UserSubscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();

            $locked->forceFill([
                'status' => SubscriptionStatus::Revoked,
                'revoked_at' => now(),
                'ends_at' => now(),
                'internal_remarks' => $remarks ?? $locked->internal_remarks,
            ])->save();

            $this->auditLogs->record($actor, 'subscription.revoked', $locked, [], $request);

            return $locked->fresh()->load(['plan', 'payments', 'assignedBy']);
        });
    }

    public function adjustExpiry(UserSubscription $subscription, CarbonInterface $endsAt, User $actor, Request $request, ?string $remarks = null): UserSubscription
    {
        return DB::transaction(function () use ($subscription, $endsAt, $actor, $request, $remarks) {
            $locked = UserSubscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            $newEndsAt = $endsAt->copy()->utc();

            if ($newEndsAt->lte($locked->starts_at)) {
                throw ValidationException::withMessages([
                    'ends_at' => ['Expiration must be after the subscription start date.'],
                ]);
            }

            $locked->forceFill([
                'ends_at' => $newEndsAt,
                'status' => $newEndsAt->gt(now()) && $locked->starts_at->lte(now())
                    ? SubscriptionStatus::Active
                    : ($locked->starts_at->gt(now()) ? SubscriptionStatus::Scheduled : SubscriptionStatus::Expired),
                'internal_remarks' => $remarks ?? $locked->internal_remarks,
            ])->save();

            $this->auditLogs->record($actor, 'subscription.expiry_adjusted', $locked, [
                'ends_at' => $newEndsAt->toIso8601String(),
            ], $request);

            return $locked->fresh()->load(['plan', 'payments', 'assignedBy']);
        });
    }

    public function syncExpiredSubscriptions(): int
    {
        return UserSubscription::query()
            ->where('status', SubscriptionStatus::Active->value)
            ->where('ends_at', '<=', now())
            ->update([
                'status' => SubscriptionStatus::Expired->value,
                'updated_at' => now(),
            ]);
    }

    public function activateScheduledDue(): int
    {
        return DB::transaction(function () {
            $due = UserSubscription::query()
                ->where('status', SubscriptionStatus::Scheduled->value)
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>', now())
                ->lockForUpdate()
                ->get();

            $count = 0;

            foreach ($due as $subscription) {
                $this->preventOrReplaceOverlaps($subscription->user, null, null, true);
                $subscription->forceFill([
                    'status' => SubscriptionStatus::Active,
                    'activated_at' => $subscription->activated_at ?? now(),
                ])->save();
                $count++;
            }

            return $count;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolvePlan(UserSubscription $subscription, array $data): SubscriptionPlan
    {
        if (! empty($data['subscription_plan_id'])) {
            $plan = SubscriptionPlan::query()
                ->whereKey($data['subscription_plan_id'])
                ->lockForUpdate()
                ->firstOrFail();
        } else {
            $plan = $subscription->plan()->lockForUpdate()->firstOrFail();
        }

        if (! $plan->is_active) {
            throw ValidationException::withMessages([
                'subscription_plan_id' => ['The selected subscription plan is inactive.'],
            ]);
        }

        return $plan;
    }

    private function markCancelledForHistory(
        UserSubscription $subscription,
        User $actor,
        Request $request,
        ?string $remarks = null,
    ): void {
        if (! in_array($subscription->status, [SubscriptionStatus::Active, SubscriptionStatus::Scheduled], true)) {
            return;
        }

        $subscription->forceFill([
            'status' => SubscriptionStatus::Cancelled,
            'cancelled_at' => now(),
            'internal_remarks' => $remarks ?? $subscription->internal_remarks,
        ])->save();

        $this->auditLogs->record($actor, 'subscription.cancelled', $subscription, [
            'reason' => 'superseded_by_new_subscription',
        ], $request);
    }

    private function preventOrReplaceOverlaps(User $user, ?User $actor, ?Request $request, bool $replaceActive): void
    {
        $active = UserSubscription::query()
            ->where('user_id', $user->id)
            ->where('status', SubscriptionStatus::Active->value)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->lockForUpdate()
            ->get();

        if ($active->isEmpty()) {
            return;
        }

        if (! $replaceActive) {
            throw ValidationException::withMessages([
                'subscription' => ['The user already has an active subscription.'],
            ]);
        }

        foreach ($active as $existing) {
            $existing->forceFill([
                'status' => SubscriptionStatus::Cancelled,
                'cancelled_at' => now(),
            ])->save();

            if ($actor && $request) {
                $this->auditLogs->record($actor, 'subscription.replaced', $existing, [], $request);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function recordPaymentIfPresent(
        UserSubscription $subscription,
        User $user,
        User $actor,
        array $data,
    ): ?SubscriptionPayment {
        if (! isset($data['amount']) || $data['amount'] === null || $data['amount'] === '') {
            return null;
        }

        return SubscriptionPayment::query()->create([
            'user_subscription_id' => $subscription->id,
            'user_id' => $user->id,
            'recorded_by' => $actor->id,
            'amount' => $data['amount'],
            'currency' => $data['currency'] ?? $subscription->plan?->currency ?? 'MMK',
            'payment_method' => $data['payment_method'] ?? null,
            'payment_reference' => $data['payment_reference'] ?? null,
            'status' => 'confirmed',
            'paid_at' => now(),
            'remarks' => $data['internal_remarks'] ?? null,
        ]);
    }
}
