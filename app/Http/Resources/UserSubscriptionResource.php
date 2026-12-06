<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\UserSubscription */
class UserSubscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $includeInternal = $request->user()?->isAdmin() ?? false;
        $endsAt = $this->ends_at;
        $remainingDays = $endsAt && $endsAt->isFuture()
            ? now()->diffInDays($endsAt)
            : 0;

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'status' => $this->status?->value ?? $this->status,
            'starts_at' => $this->starts_at,
            'ends_at' => $this->ends_at,
            'activated_at' => $this->activated_at,
            'cancelled_at' => $this->cancelled_at,
            'revoked_at' => $this->revoked_at,
            'remaining_days' => (int) $remainingDays,
            'is_currently_active' => $this->isCurrentlyActive(),
            'payment_method' => $this->when($includeInternal, $this->payment_method),
            'payment_reference' => $this->when($includeInternal, $this->payment_reference),
            'internal_remarks' => $this->when($includeInternal, $this->internal_remarks),
            'plan' => new SubscriptionPlanResource($this->whenLoaded('plan')),
            'payments' => SubscriptionPaymentResource::collection($this->whenLoaded('payments')),
            'assigned_by' => $this->when(
                $includeInternal && $this->relationLoaded('assignedBy'),
                fn () => $this->assignedBy ? [
                    'id' => $this->assignedBy->id,
                    'uuid' => $this->assignedBy->uuid,
                    'name' => $this->assignedBy->name,
                    'email' => $this->assignedBy->email,
                ] : null,
            ),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
