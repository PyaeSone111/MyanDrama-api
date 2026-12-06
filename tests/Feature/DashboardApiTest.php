<?php

namespace Tests\Feature;

use App\Enums\PublicationStatus;
use App\Enums\ReleaseStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\VideoProcessingStatus;
use App\Models\Episode;
use App\Models\Series;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(SubscriptionPlanSeeder::class);
    }

    public function test_admin_can_load_dashboard_stats(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $user = User::factory()->create();
        $user->assignRole('user');

        $plan = SubscriptionPlan::query()->where('slug', 'monthly')->firstOrFail();
        UserSubscription::query()->create([
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => SubscriptionStatus::Active,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(3),
            'activated_at' => now()->subDay(),
        ]);

        $series = Series::query()->create([
            'title' => 'Dash Series',
            'slug' => 'dash-series',
            'publication_status' => PublicationStatus::Published,
            'release_status' => ReleaseStatus::Ongoing,
            'published_at' => now(),
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);

        Episode::query()->create([
            'series_id' => $series->id,
            'episode_number' => 1,
            'title' => 'EP01',
            'duration_seconds' => 0,
            'video_processing_status' => VideoProcessingStatus::Failed,
            'bunny_video_id' => 'fail-video',
            'bunny_library_id' => 'lib',
            'publication_status' => PublicationStatus::Draft,
            'display_order' => 1,
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.total_users', 2)
            ->assertJsonPath('data.active_premium_users', 1)
            ->assertJsonPath('data.published_series', 1)
            ->assertJsonPath('data.video_processing_failures', 1)
            ->assertJsonPath('data.subscriptions_expiring_soon', 1);
    }
}
