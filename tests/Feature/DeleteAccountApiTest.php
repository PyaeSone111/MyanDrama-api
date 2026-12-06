<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Models\Episode;
use App\Models\Favourite;
use App\Models\SavedItem;
use App\Models\Series;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use App\Models\WatchHistory;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeleteAccountApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(SubscriptionPlanSeeder::class);
    }

    public function test_customer_can_soft_delete_account_cancel_subscription_keep_related_data_and_revoke_tokens(): void
    {
        $password = 'Password123!';
        $user = User::factory()->create([
            'email' => 'delete-me@example.com',
            'password' => $password,
        ]);
        $user->assignRole('user');

        $series = Series::query()->create([
            'title' => 'Delete Account Fixture',
            'slug' => 'delete-account-fixture',
            'created_by' => $user->id,
        ]);
        $episode = Episode::query()->create([
            'series_id' => $series->id,
            'episode_number' => 1,
            'title' => 'Episode 1',
            'created_by' => $user->id,
        ]);

        WatchHistory::query()->create([
            'user_id' => $user->id,
            'series_id' => $series->id,
            'episode_id' => $episode->id,
            'position_seconds' => 120,
            'duration_seconds' => 600,
            'completion_percentage' => 20,
            'last_watched_at' => now(),
        ]);
        Favourite::query()->create([
            'user_id' => $user->id,
            'favouritable_type' => Series::class,
            'favouritable_id' => $series->id,
        ]);
        SavedItem::query()->create([
            'user_id' => $user->id,
            'saveable_type' => Series::class,
            'saveable_id' => $series->id,
        ]);

        $subscription = UserSubscription::query()->create([
            'user_id' => $user->id,
            'subscription_plan_id' => SubscriptionPlan::query()->where('slug', 'monthly')->firstOrFail()->id,
            'assigned_by' => $user->id,
            'status' => SubscriptionStatus::Active,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'activated_at' => now()->subDay(),
        ]);

        $token = $user->createToken('customer')->plainTextToken;

        $this->withToken($token)
            ->deleteJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.deleted', true);

        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->assertDatabaseHas('watch_histories', ['user_id' => $user->id, 'episode_id' => $episode->id]);
        $this->assertDatabaseHas('favourites', ['user_id' => $user->id, 'favouritable_id' => $series->id]);
        $this->assertDatabaseHas('saved_items', ['user_id' => $user->id, 'saveable_id' => $series->id]);
        $this->assertDatabaseHas('user_subscriptions', [
            'id' => $subscription->id,
            'status' => SubscriptionStatus::Cancelled->value,
            'internal_remarks' => 'account_deleted',
        ]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);

        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'delete-me@example.com',
            'password' => $password,
        ])->assertUnprocessable();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Delete Me Again',
            'email' => 'delete-me@example.com',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertJsonValidationErrors(['email']);
    }
}
