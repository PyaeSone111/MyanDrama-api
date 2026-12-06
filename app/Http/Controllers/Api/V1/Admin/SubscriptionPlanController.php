<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSubscriptionPlanRequest;
use App\Http\Requests\Admin\UpdateSubscriptionPlanRequest;
use App\Http\Resources\SubscriptionPlanResource;
use App\Models\SubscriptionPlan;
use App\Services\Subscription\SubscriptionPlanService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionPlanController extends Controller
{
    public function __construct(
        private readonly SubscriptionPlanService $plans,
    ) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('subscriptions.view'), 403);

        $plans = SubscriptionPlan::query()
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();

        return ApiResponse::data(SubscriptionPlanResource::collection($plans));
    }

    public function store(StoreSubscriptionPlanRequest $request): JsonResponse
    {
        $plan = $this->plans->create($request->validated(), $request->user(), $request);

        return ApiResponse::data(new SubscriptionPlanResource($plan), 201);
    }

    public function show(Request $request, SubscriptionPlan $plan): JsonResponse
    {
        abort_unless($request->user()?->can('subscriptions.view'), 403);

        return ApiResponse::data(new SubscriptionPlanResource($plan));
    }

    public function update(UpdateSubscriptionPlanRequest $request, SubscriptionPlan $plan): JsonResponse
    {
        $updated = $this->plans->update($plan, $request->validated(), $request->user(), $request);

        return ApiResponse::data(new SubscriptionPlanResource($updated));
    }

    public function destroy(Request $request, SubscriptionPlan $plan): JsonResponse
    {
        abort_unless($request->user()?->can('subscriptions.manage'), 403);

        $this->plans->delete($plan, $request->user(), $request);

        return ApiResponse::data(['deleted' => true]);
    }
}
