<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserSubscriptionResource;
use App\Models\SystemSetting;
use App\Models\UserSubscription;
use App\Services\Subscription\SubscriptionEntitlementService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function __construct(
        private readonly SubscriptionEntitlementService $entitlements,
    ) {}

    public function current(Request $request): JsonResponse
    {
        $user = $request->user();
        $active = $this->entitlements->activeSubscriptionFor($user);

        $contactLabel = SystemSetting::query()->where('key', 'subscription.contact_button_label')->value('value');
        $contactUrl = SystemSetting::query()->where('key', 'subscription.contact_url')->value('value');

        return ApiResponse::data([
            'is_premium' => $active !== null,
            'subscription' => $active
                ? new UserSubscriptionResource($active->load('plan'))
                : null,
            'contact' => [
                'label' => $contactLabel,
                'url' => is_array($contactUrl) ? ($contactUrl['url'] ?? null) : null,
            ],
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        $history = UserSubscription::query()
            ->where('user_id', $request->user()->id)
            ->with('plan')
            ->latest('id')
            ->paginate((int) $request->integer('per_page', 20));

        return ApiResponse::data(
            UserSubscriptionResource::collection($history->items()),
            200,
            [
                'current_page' => $history->currentPage(),
                'per_page' => $history->perPage(),
                'total' => $history->total(),
                'last_page' => $history->lastPage(),
            ],
        );
    }
}
