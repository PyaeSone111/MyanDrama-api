<?php

namespace App\Services\Subscription;

use App\Models\SubscriptionPlan;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SubscriptionPlanService
{
    public function __construct(
        private readonly AuditLogService $auditLogs,
    ) {}

    public function create(array $data, $actor, Request $request): SubscriptionPlan
    {
        $plan = SubscriptionPlan::query()->create([
            'name' => $data['name'],
            'slug' => $data['slug'] ?? Str::slug($data['name']),
            'duration_months' => $data['duration_months'],
            'price' => $data['price'],
            'currency' => $data['currency'] ?? 'MMK',
            'description' => $data['description'] ?? null,
            'benefits' => $data['benefits'] ?? [],
            'is_active' => $data['is_active'] ?? true,
            'display_order' => $data['display_order'] ?? 0,
        ]);

        $this->auditLogs->record($actor, 'subscription_plan.created', $plan, $data, $request);

        return $plan;
    }

    public function update(SubscriptionPlan $plan, array $data, $actor, Request $request): SubscriptionPlan
    {
        $plan->fill(collect($data)->only([
            'name',
            'slug',
            'duration_months',
            'price',
            'currency',
            'description',
            'benefits',
            'is_active',
            'display_order',
        ])->all());
        $plan->save();

        $this->auditLogs->record($actor, 'subscription_plan.updated', $plan, $data, $request);

        return $plan->fresh();
    }

    public function delete(SubscriptionPlan $plan, $actor, Request $request): void
    {
        $plan->delete();
        $this->auditLogs->record($actor, 'subscription_plan.deleted', $plan, [], $request);
    }
}
