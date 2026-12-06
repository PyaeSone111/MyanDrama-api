<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class MutateSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('subscriptions.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:36'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'subscription_plan_id' => ['nullable', 'integer', 'exists:subscription_plans,id'],
            'payment_method' => ['nullable', 'string', 'max:120'],
            'payment_reference' => ['nullable', 'string', 'max:190'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'internal_remarks' => ['nullable', 'string'],
            'remarks' => ['nullable', 'string'],
        ];
    }
}
