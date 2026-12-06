<?php

namespace Tests\Feature;

use App\Enums\PublicationStatus;
use App\Enums\ReleaseStatus;
use App\Enums\VideoProcessingStatus;
use App\Models\Episode;
use App\Models\Series;
use App\Models\User;
use App\Models\ViewEvent;
use App\Services\Analytics\AnalyticsService;
use App\Services\Content\CatalogCache;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AnalyticsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_watch_progress_records_qualified_view_once_per_day(): void
    {
        [$user, $series, $episode] = $this->fixture();
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/episodes/'.$episode->uuid.'/progress', [
            'position_seconds' => 12,
            'duration_seconds' => 120,
        ])->assertOk();

        $this->assertSame(1, ViewEvent::query()->count());
        $this->assertTrue((bool) ViewEvent::query()->first()->is_qualified);
        $this->assertSame(1, $series->fresh()->view_count);
        $this->assertSame(1, $episode->fresh()->view_count);

        $this->putJson('/api/v1/episodes/'.$episode->uuid.'/progress', [
            'position_seconds' => 40,
            'duration_seconds' => 120,
            'progress_version' => 1,
        ])->assertOk();

        $this->assertSame(1, ViewEvent::query()->count());
        $this->assertSame(1, $series->fresh()->view_count);
    }

    public function test_aggregate_and_trending_and_admin_analytics(): void
    {
        [$user, $series, $episode] = $this->fixture();
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/episodes/'.$episode->uuid.'/progress', [
            'position_seconds' => 15,
            'duration_seconds' => 100,
        ])->assertOk();

        $analytics = app(AnalyticsService::class);
        $agg = $analytics->aggregateDaily(now());
        $this->assertSame(1, $agg['series_metrics']);

        $updated = $analytics->recalculateTrending();
        $this->assertGreaterThan(0, $updated);
        $this->assertGreaterThan(0, (float) $series->fresh()->trending_score);

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/analytics?days=7')
            ->assertOk()
            ->assertJsonPath('data.qualified_views', 1);

        $this->getJson('/api/v1/admin/audit-logs')->assertOk();
    }

    public function test_home_catalog_is_cached_and_invalidated_on_publish(): void
    {
        Cache::flush();
        [, $series] = $this->fixture();

        $this->getJson('/api/v1/home')->assertOk();
        $this->assertTrue(Cache::has(CatalogCache::HOME));

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        Sanctum::actingAs($admin);

        $this->postJson('/api/v1/admin/series/'.$series->uuid.'/unpublish')->assertOk();
        $this->assertFalse(Cache::has(CatalogCache::HOME));
    }

    /**
     * @return array{0: User, 1: Series, 2: Episode}
     */
    private function fixture(): array
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $series = Series::query()->create([
            'title' => 'Analytics Series',
            'slug' => 'analytics-series-'.uniqid(),
            'publication_status' => PublicationStatus::Published,
            'release_status' => ReleaseStatus::Ongoing,
            'published_at' => now(),
            'free_episode_count' => 2,
            'like_count' => 0,
            'view_count' => 0,
            'trending_score' => 0,
            'trending_override' => false,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $episode = Episode::query()->create([
            'series_id' => $series->id,
            'episode_number' => 1,
            'title' => 'EP01',
            'duration_seconds' => 120,
            'video_processing_status' => VideoProcessingStatus::Ready,
            'bunny_video_id' => 'video-analytics-1',
            'bunny_library_id' => 'lib',
            'publication_status' => PublicationStatus::Published,
            'display_order' => 1,
            'view_count' => 0,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        return [$user, $series, $episode];
    }
}
