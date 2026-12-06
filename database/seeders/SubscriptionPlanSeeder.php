<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            ['name' => 'Monthly', 'slug' => 'monthly', 'duration_months' => 1, 'price' => 4999, 'display_order' => 1],
            ['name' => 'Quarterly', 'slug' => 'quarterly', 'duration_months' => 3, 'price' => 12999, 'display_order' => 2],
            ['name' => 'Half-yearly', 'slug' => 'half-yearly', 'duration_months' => 6, 'price' => 23999, 'display_order' => 3],
            ['name' => 'Yearly', 'slug' => 'yearly', 'duration_months' => 12, 'price' => 42999, 'display_order' => 4],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::query()->updateOrCreate(
                ['slug' => $plan['slug']],
                [
                    'name' => $plan['name'],
                    'duration_months' => $plan['duration_months'],
                    'price' => $plan['price'],
                    'currency' => 'MMK',
                    'description' => $plan['name'].' premium access',
                    'benefits' => [
                        'Watch all premium episodes',
                        'Continue watching across devices',
                        'Priority access to new releases',
                    ],
                    'is_active' => true,
                    'display_order' => $plan['display_order'],
                ],
            );
        }
    }
}
