<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignSubscriptionRequest;
use App\Http\Requests\Admin\MutateSubscriptionRequest;
use App\Http\Resources\UserSubscriptionResource;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\Subscription\SubscriptionService;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
    ) {}

    public function indexForUser(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()?->can('subscriptions.view'), 403);

        $items = UserSubscription::query()
            ->where('user_id', $user->id)
            ->with(['plan', 'payments', 'assignedBy'])
            ->latest('id')
            ->get();

        return ApiResponse::data(UserSubscriptionResource::collection($items));
    }

    public function assign(AssignSubscriptionRequest $request, User $user): JsonResponse
    {
        $subscription = $this->subscriptions->assign(
            $user,
            $request->validated(),
            $request->user(),
            $request,
        );

        return ApiResponse::data(new UserSubscriptionResource($subscription), 201);
    }

    public function show(Request $request, UserSubscription $subscription): JsonResponse
    {
        abort_unless($request->user()?->can('subscriptions.view'), 403);

        return ApiResponse::data(new UserSubscriptionResource(
            $subscription->load(['plan', 'payments', 'assignedBy'])
        ));
    }

    public function renew(MutateSubscriptionRequest $request, UserSubscription $subscription): JsonResponse
    {
        $renewed = $this->subscriptions->renew(
            $subscription,
            $request->validated(),
            $request->user(),
            $request,
        );

        return ApiResponse::data(new UserSubscriptionResource($renewed));
    }

    public function extend(MutateSubscriptionRequest $request, UserSubscription $subscription): JsonResponse
    {
        $extended = $this->subscriptions->extend(
            $subscription,
            $request->validated(),
            $request->user(),
            $request,
        );

        return ApiResponse::data(new UserSubscriptionResource($extended));
    }

    public function cancel(MutateSubscriptionRequest $request, UserSubscription $subscription): JsonResponse
    {
        $cancelled = $this->subscriptions->cancel(
            $subscription,
            $request->user(),
            $request,
            $request->input('remarks'),
        );

        return ApiResponse::data(new UserSubscriptionResource($cancelled));
    }

    public function revoke(MutateSubscriptionRequest $request, UserSubscription $subscription): JsonResponse
    {
        $revoked = $this->subscriptions->revoke(
            $subscription,
            $request->user(),
            $request,
            $request->input('remarks'),
        );

        return ApiResponse::data(new UserSubscriptionResource($revoked));
    }

    public function adjustExpiry(MutateSubscriptionRequest $request, UserSubscription $subscription): JsonResponse
    {
        $request->validate([
            'ends_at' => ['required', 'date'],
        ]);

        $adjusted = $this->subscriptions->adjustExpiry(
            $subscription,
            Carbon::parse($request->input('ends_at')),
            $request->user(),
            $request,
            $request->input('remarks'),
        );

        return ApiResponse::data(new UserSubscriptionResource($adjusted));
    }

    public function change(MutateSubscriptionRequest $request, UserSubscription $subscription): JsonResponse
    {
        $request->validate([
            'subscription_plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
        ]);

        $plan = SubscriptionPlan::query()->findOrFail($request->integer('subscription_plan_id'));

        $changed = $this->subscriptions->change(
            $subscription,
            $plan,
            $request->validated(),
            $request->user(),
            $request,
        );

        return ApiResponse::data(new UserSubscriptionResource($changed));
    }

    public function upgrade(MutateSubscriptionRequest $request, UserSubscription $subscription): JsonResponse
    {
        return $this->change($request, $subscription);
    }
}
