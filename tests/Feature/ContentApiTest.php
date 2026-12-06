<?php

namespace Tests\Feature;

use App\Enums\EpisodeAccessType;
use App\Enums\PublicationStatus;
use App\Enums\ReleaseStatus;
use App\Enums\VideoProcessingStatus;
use App\Models\Category;
use App\Models\Episode;
use App\Models\Series;
use App\Models\User;
use App\Services\Content\EpisodeAccessService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ContentApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(CategorySeeder::class);
    }

    public function test_admin_can_create_publish_series_and_list_publicly(): void
    {
        $admin = $this->admin();
        Sanctum::actingAs($admin);

        $categoryId = Category::query()->where('slug', 'romance')->value('id');

        $create = $this->postJson('/api/v1/admin/series', [
            'title' => 'Night CEO',
            'title_my' => 'ညစီအီးအို',
            'free_episode_count' => 2,
            'expected_total_episodes' => 5,
            'release_status' => ReleaseStatus::Ongoing->value,
            'category_ids' => [$categoryId],
            'tags' => ['ceo', 'revenge'],
        ])->assertCreated();

        $seriesUuid = $create->json('data.uuid');

        $this->postJson('/api/v1/admin/series/'.$seriesUuid.'/publish')
            ->assertOk()
            ->assertJsonPath('data.publication_status', PublicationStatus::Published->value);

        $this->getJson('/api/v1/series')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'night-ceo']);

        $this->getJson('/api/v1/search?search=ညစီ')
            ->assertOk()
            ->assertJsonFragment(['title_my' => 'ညစီအီးအို']);
    }

    public function test_series_level_free_episode_rules_and_episode_overrides(): void
    {
        $admin = $this->admin();
        $series = $this->makePublishedSeries($admin, freeCount: 2);

        $ep1 = $this->makeEpisode($series, $admin, 1, ready: true, published: true);
        $ep3 = $this->makeEpisode($series, $admin, 3, ready: true, published: true);
        $ep4 = $this->makeEpisode($series, $admin, 4, ready: true, published: true, access: EpisodeAccessType::Free);

        $access = app(EpisodeAccessService::class);

        $this->assertSame('free', $access->resolveAccess($ep1->fresh()->load('series')));
        $this->assertSame('premium', $access->resolveAccess($ep3->fresh()->load('series')));
        $this->assertSame('free', $access->resolveAccess($ep4->fresh()->load('series')));

        $this->getJson('/api/v1/series/'.$series->slug.'/episodes')
            ->assertOk()
            ->assertJsonPath('data.0.resolved_access', 'free')
            ->assertJsonPath('data.0.is_locked', false)
            ->assertJsonPath('data.1.resolved_access', 'premium')
            ->assertJsonPath('data.1.is_locked', true)
            ->assertJsonPath('data.2.resolved_access', 'free')
            ->assertJsonPath('data.2.is_locked', false);
    }

    public function test_failed_or_unready_video_cannot_be_published(): void
    {
        $admin = $this->admin();
        Sanctum::actingAs($admin);

        $series = $this->makePublishedSeries($admin);
        $episode = $this->makeEpisode($series, $admin, 1, ready: false, published: false);

        $this->postJson('/api/v1/admin/episodes/'.$episode->uuid.'/publish')
            ->assertStatus(422);
    }

    public function test_draft_series_is_hidden_from_public_catalog(): void
    {
        $admin = $this->admin();
        $series = Series::query()->create([
            'title' => 'Hidden Draft',
            'slug' => 'hidden-draft',
            'publication_status' => PublicationStatus::Draft,
            'release_status' => ReleaseStatus::Upcoming,
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);

        $this->getJson('/api/v1/series/'.$series->slug)->assertNotFound();
        $this->getJson('/api/v1/home')->assertOk();
    }

    public function test_admin_can_bulk_create_episodes_and_bulk_change_access(): void
    {
        $admin = $this->admin();
        Sanctum::actingAs($admin);
        $series = $this->makePublishedSeries($admin);

        $this->postJson('/api/v1/admin/series/'.$series->uuid.'/episodes/bulk', [
            'episodes' => [
                ['episode_number' => 1, 'title' => 'EP01'],
                ['episode_number' => 2, 'title' => 'EP02'],
                ['episode_number' => 3, 'title' => 'EP03'],
            ],
        ])->assertCreated()->assertJsonCount(3, 'data');

        $ids = Episode::query()->where('series_id', $series->id)->pluck('uuid')->all();

        $this->postJson('/api/v1/admin/episodes/bulk-access', [
            'episode_ids' => $ids,
            'access_type' => EpisodeAccessType::Premium->value,
        ])->assertOk()->assertJsonPath('data.updated', 3);
    }

    public function test_duplicate_episode_numbers_are_rejected(): void
    {
        $admin = $this->admin();
        Sanctum::actingAs($admin);
        $series = $this->makePublishedSeries($admin);
        $this->makeEpisode($series, $admin, 1, ready: true, published: false);

        $this->postJson('/api/v1/admin/series/'.$series->uuid.'/episodes', [
            'episode_number' => 1,
            'title' => 'Duplicate',
        ])->assertStatus(422);
    }

    public function test_home_and_categories_endpoints_return_data(): void
    {
        $admin = $this->admin();
        $this->makePublishedSeries($admin);

        $this->getJson('/api/v1/home')
            ->assertOk()
            ->assertJsonStructure(['data' => ['banners', 'featured', 'trending', 'latest', 'categories']]);

        $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonFragment(['slug' => 'romance']);
    }

    public function test_admin_can_delete_series_and_queue_bunny_video_cleanup(): void
    {
        \Illuminate\Support\Facades\Bus::fake();

        $admin = $this->admin();
        Sanctum::actingAs($admin);
        $series = $this->makePublishedSeries($admin);
        $episodeA = $this->makeEpisode($series, $admin, 1, ready: true, published: true);
        $episodeB = $this->makeEpisode($series, $admin, 2, ready: true, published: true);

        $this->deleteJson('/api/v1/admin/series/'.$series->uuid)
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        $this->assertSoftDeleted('series', ['id' => $series->id]);
        $this->assertSoftDeleted('episodes', ['id' => $episodeA->id]);
        $this->assertSoftDeleted('episodes', ['id' => $episodeB->id]);

        \Illuminate\Support\Facades\Bus::assertDispatched(\App\Jobs\DeleteBunnyVideosJob::class, function ($job) use ($episodeA, $episodeB) {
            $ids = $job->videoIds;
            sort($ids);
            $expected = [$episodeA->bunny_video_id, $episodeB->bunny_video_id];
            sort($expected);

            return $ids === $expected;
        });
    }

    public function test_admin_can_bulk_import_multiple_series_with_episodes(): void
    {
        $admin = $this->admin();
        Sanctum::actingAs($admin);
        $categoryId = Category::query()->where('slug', 'romance')->value('id');

        $response = $this->postJson('/api/v1/admin/bulk-import/series', [
            'items' => [
                [
                    'client_key' => 'series-a',
                    'title' => 'Broken Heart',
                    'free_episode_count' => 2,
                    'category_ids' => [$categoryId],
                    'episodes' => [
                        ['client_key' => 'series-a-1', 'episode_number' => 1, 'title' => 'EP01'],
                        ['client_key' => 'series-a-2', 'episode_number' => 2, 'title' => 'EP02'],
                    ],
                ],
                [
                    'client_key' => 'series-b',
                    'title' => 'Love Story',
                    'episodes' => [
                        ['client_key' => 'series-b-1', 'episode_number' => 1],
                    ],
                ],
            ],
        ])->assertCreated()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.client_key', 'series-a')
            ->assertJsonPath('data.0.series.title', 'Broken Heart')
            ->assertJsonCount(2, 'data.0.episodes')
            ->assertJsonPath('data.1.episodes.0.episode.title', 'Episode 1');

        $this->assertDatabaseHas('series', ['title' => 'Broken Heart']);
        $this->assertDatabaseHas('series', ['title' => 'Love Story']);
        $this->assertSame(3, Episode::query()->count());
        $this->assertSame(2, (int) $response->json('data.0.series.expected_total_episodes'));
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function makePublishedSeries(User $admin, int $freeCount = 3): Series
    {
        return Series::query()->create([
            'title' => 'Demo Series '.$freeCount,
            'slug' => 'demo-series-'.$freeCount.'-'.uniqid(),
            'free_episode_count' => $freeCount,
            'expected_total_episodes' => 10,
            'publication_status' => PublicationStatus::Published,
            'release_status' => ReleaseStatus::Ongoing,
            'published_at' => now(),
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);
    }

    private function makeEpisode(
        Series $series,
        User $admin,
        int $number,
        bool $ready,
        bool $published,
        EpisodeAccessType $access = EpisodeAccessType::Inherit,
    ): Episode {
        return Episode::query()->create([
            'series_id' => $series->id,
            'episode_number' => $number,
            'title' => 'Episode '.$number,
            'access_type' => $access,
            'video_processing_status' => $ready ? VideoProcessingStatus::Ready : VideoProcessingStatus::Pending,
            'bunny_video_id' => $ready ? 'video-'.$series->id.'-'.$number : null,
            'bunny_library_id' => $ready ? 'library-demo' : null,
            'publication_status' => $published ? PublicationStatus::Published : PublicationStatus::Draft,
            'display_order' => $number,
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);
    }
}
