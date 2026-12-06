<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\Subscription\SubscriptionEntitlementService;
use App\Support\CalendarMonths;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SubscriptionApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(SubscriptionPlanSeeder::class);
    }

    public function test_public_can_list_active_subscription_plans(): void
    {
        $this->getJson('/api/v1/subscription-plans')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(4, 'data');
    }

    public function test_admin_can_assign_monthly_subscription(): void
    {
        [$admin, $user, $plan] = $this->adminUserAndPlan('monthly');

        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/v1/admin/users/'.$user->uuid.'/subscriptions', [
            'subscription_plan_id' => $plan->id,
            'activate_immediately' => true,
            'amount' => 4999,
            'currency' => 'MMK',
            'payment_method' => 'manual_transfer',
            'payment_reference' => 'KBZ-001',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', SubscriptionStatus::Active->value)
            ->assertJsonPath('data.plan.slug', 'monthly');

        $this->assertTrue(app(SubscriptionEntitlementService::class)->userHasPremiumAccess($user->fresh()));
    }

    public function test_admin_can_assign_quarterly_half_yearly_and_yearly_plans(): void
    {
        [$admin, $user] = $this->adminAndUser();
        Sanctum::actingAs($admin);

        foreach (['quarterly' => 3, 'half-yearly' => 6, 'yearly' => 12] as $slug => $months) {
            $target = User::factory()->create();
            $target->assignRole('user');
            $plan = SubscriptionPlan::query()->where('slug', $slug)->firstOrFail();

            $response = $this->postJson('/api/v1/admin/users/'.$target->uuid.'/subscriptions', [
                'subscription_plan_id' => $plan->id,
                'activate_immediately' => true,
            ])->assertCreated();

            $startsAt = now()->utc();
            $expectedEnds = CalendarMonths::add($startsAt, $months)->toDateString();

            $this->assertSame(
                $expectedEnds,
                substr((string) $response->json('data.ends_at'), 0, 10),
            );
        }
    }

    public function test_renewing_active_subscription_extends_from_existing_expiration(): void
    {
        [$admin, $user, $plan] = $this->adminUserAndPlan('monthly');
        $halfYearly = SubscriptionPlan::query()->where('slug', 'half-yearly')->firstOrFail();
        Sanctum::actingAs($admin);

        $assign = $this->postJson('/api/v1/admin/users/'.$user->uuid.'/subscriptions', [
            'subscription_plan_id' => $plan->id,
            'activate_immediately' => true,
        ])->assertCreated();

        $subscriptionUuid = $assign->json('data.uuid');
        $originalEndsAt = $assign->json('data.ends_at');

        $renew = $this->postJson('/api/v1/admin/subscriptions/'.$subscriptionUuid.'/renew', [
            'subscription_plan_id' => $halfYearly->id,
        ])->assertOk();

        $expected = CalendarMonths::add(
            \Carbon\Carbon::parse($originalEndsAt),
            6,
        )->toDateString();

        $this->assertSame($expected, substr((string) $renew->json('data.ends_at'), 0, 10));
        $this->assertSame($halfYearly->id, $renew->json('data.plan.id'));
        $this->assertNotSame($subscriptionUuid, $renew->json('data.uuid'));

        $this->getJson('/api/v1/admin/users/'.$user->uuid.'/subscriptions')
            ->assertOk()
            ->assertJsonFragment(['status' => SubscriptionStatus::Cancelled->value])
            ->assertJsonFragment(['status' => SubscriptionStatus::Active->value]);
    }

    public function test_changing_plan_recalculates_from_original_start_and_keeps_history(): void
    {
        [$admin, $user, $plan] = $this->adminUserAndPlan('monthly');
        $quarterly = SubscriptionPlan::query()->where('slug', 'quarterly')->firstOrFail();
        Sanctum::actingAs($admin);

        $startsAt = now()->utc()->subDays(10)->startOfDay();

        $assign = $this->postJson('/api/v1/admin/users/'.$user->uuid.'/subscriptions', [
            'subscription_plan_id' => $plan->id,
            'starts_at' => $startsAt->toIso8601String(),
            'activate_immediately' => true,
        ])->assertCreated();

        $subscriptionUuid = $assign->json('data.uuid');
        $expectedEnds = CalendarMonths::add($startsAt, 3)->toDateString();
        $previousEnds = CalendarMonths::add($startsAt, 1)->toDateString();

        $change = $this->postJson('/api/v1/admin/subscriptions/'.$subscriptionUuid.'/change', [
            'subscription_plan_id' => $quarterly->id,
        ])->assertOk();

        $this->assertSame($startsAt->toDateString(), substr((string) $change->json('data.starts_at'), 0, 10));
        $this->assertSame($expectedEnds, substr((string) $change->json('data.ends_at'), 0, 10));
        $this->assertSame($quarterly->id, $change->json('data.plan.id'));
        $this->assertNotSame($subscriptionUuid, $change->json('data.uuid'));

        $previous = UserSubscription::query()->where('uuid', $subscriptionUuid)->firstOrFail();
        $this->assertSame(SubscriptionStatus::Cancelled, $previous->status);
        $this->assertSame($previousEnds, $previous->ends_at->toDateString());
    }

    public function test_admin_can_adjust_subscription_end_date(): void
    {
        [$admin, $user, $plan] = $this->adminUserAndPlan('monthly');
        Sanctum::actingAs($admin);

        $assign = $this->postJson('/api/v1/admin/users/'.$user->uuid.'/subscriptions', [
            'subscription_plan_id' => $plan->id,
            'activate_immediately' => true,
        ])->assertCreated();

        $this->postJson('/api/v1/admin/subscriptions/'.$assign->json('data.uuid').'/adjust-expiry', [
            'ends_at' => now()->addDays(45)->toIso8601String(),
        ])->assertOk()
            ->assertJsonPath('data.status', SubscriptionStatus::Active->value);
    }

    public function test_users_cannot_modify_their_own_subscription_through_customer_api(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        Sanctum::actingAs($user);

        $plan = SubscriptionPlan::query()->where('slug', 'monthly')->firstOrFail();

        $this->postJson('/api/v1/admin/users/'.$user->uuid.'/subscriptions', [
            'subscription_plan_id' => $plan->id,
        ])->assertForbidden();

        $this->getJson('/api/v1/me/subscription')
            ->assertOk()
            ->assertJsonPath('data.is_premium', false);
    }

    public function test_expired_and_revoked_subscriptions_do_not_grant_premium(): void
    {
        [$admin, $user, $plan] = $this->adminUserAndPlan('monthly');
        Sanctum::actingAs($admin);

        $assign = $this->postJson('/api/v1/admin/users/'.$user->uuid.'/subscriptions', [
            'subscription_plan_id' => $plan->id,
            'activate_immediately' => true,
        ])->assertCreated();

        $subscription = UserSubscription::query()->where('uuid', $assign->json('data.uuid'))->firstOrFail();

        $this->postJson('/api/v1/admin/subscriptions/'.$subscription->uuid.'/revoke')
            ->assertOk()
            ->assertJsonPath('data.status', SubscriptionStatus::Revoked->value);

        $this->assertFalse(app(SubscriptionEntitlementService::class)->userHasPremiumAccess($user->fresh()));
    }

    public function test_scheduled_subscription_does_not_grant_access_before_start_date(): void
    {
        [$admin, $user, $plan] = $this->adminUserAndPlan('monthly');
        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/admin/users/'.$user->uuid.'/subscriptions', [
            'subscription_plan_id' => $plan->id,
            'starts_at' => now()->addDays(3)->toIso8601String(),
            'activate_immediately' => false,
        ])->assertCreated()
            ->assertJsonPath('data.status', SubscriptionStatus::Scheduled->value);

        $this->assertFalse(app(SubscriptionEntitlementService::class)->userHasPremiumAccess($user->fresh()));
    }

    public function test_calendar_month_assignment_avoids_date_overflow(): void
    {
        [$admin, $user, $plan] = $this->adminUserAndPlan('monthly');
        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/v1/admin/users/'.$user->uuid.'/subscriptions', [
            'subscription_plan_id' => $plan->id,
            'starts_at' => '2024-01-31T00:00:00Z',
            'activate_immediately' => true,
        ])->assertCreated();

        $this->assertSame('2024-02-29', substr((string) $response->json('data.ends_at'), 0, 10));
    }

    public function test_user_subscription_history_hides_internal_remarks(): void
    {
        [$admin, $user, $plan] = $this->adminUserAndPlan('monthly');
        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/admin/users/'.$user->uuid.'/subscriptions', [
            'subscription_plan_id' => $plan->id,
            'activate_immediately' => true,
            'internal_remarks' => 'paid at office',
        ])->assertCreated();

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me/subscription/history')
            ->assertOk()
            ->assertJsonMissing(['paid at office']);
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function adminAndUser(): array
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $user = User::factory()->create();
        $user->assignRole('user');

        return [$admin, $user];
    }

    /**
     * @return array{0: User, 1: User, 2: SubscriptionPlan}
     */
    private function adminUserAndPlan(string $slug): array
    {
        [$admin, $user] = $this->adminAndUser();
        $plan = SubscriptionPlan::query()->where('slug', $slug)->firstOrFail();

        return [$admin, $user, $plan];
    }
}
