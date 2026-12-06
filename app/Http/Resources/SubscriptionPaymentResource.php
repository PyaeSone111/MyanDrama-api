<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\SubscriptionPayment */
class SubscriptionPaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $includeInternal = $request->user()?->isAdmin() ?? false;

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'payment_method' => $this->payment_method,
            'payment_reference' => $this->payment_reference,
            'status' => $this->status,
            'paid_at' => $this->paid_at,
            'remarks' => $this->when($includeInternal, $this->remarks),
            'created_at' => $this->created_at,
        ];
    }
}
