<?php

namespace Tests\Feature;

use App\Enums\CommentModerationStatus;
use App\Enums\PublicationStatus;
use App\Enums\ReleaseStatus;
use App\Enums\VideoProcessingStatus;
use App\Models\Comment;
use App\Models\Episode;
use App\Models\Series;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EngagementApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_user_can_like_favourite_save_series_idempotently(): void
    {
        [$user, $series] = $this->userAndSeries();
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/series/'.$series->uuid.'/like')->assertOk()->assertJsonPath('data.liked', true);
        $this->putJson('/api/v1/series/'.$series->uuid.'/like')->assertOk()->assertJsonPath('data.liked', true);
        $this->assertSame(1, $series->fresh()->like_count);

        $this->putJson('/api/v1/series/'.$series->uuid.'/favourite')->assertOk();
        $this->putJson('/api/v1/series/'.$series->uuid.'/save')->assertOk();

        $this->getJson('/api/v1/me/favourites')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/me/saved')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/me/likes')->assertOk()->assertJsonCount(1, 'data');

        $this->deleteJson('/api/v1/series/'.$series->uuid.'/like')->assertOk()->assertJsonPath('data.liked', false);
        $this->assertSame(0, $series->fresh()->like_count);
    }

    public function test_comments_and_admin_moderation_flow(): void
    {
        [$user, $series] = $this->userAndSeries();
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Sanctum::actingAs($user);
        $create = $this->postJson('/api/v1/series/'.$series->uuid.'/comments', [
            'body' => 'Great drama!',
        ])->assertCreated();

        $commentUuid = $create->json('data.uuid');

        $this->getJson('/api/v1/series/'.$series->uuid.'/comments')
            ->assertOk()
            ->assertJsonFragment(['body' => 'Great drama!']);

        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/admin/comments/'.$commentUuid.'/hide')
            ->assertOk()
            ->assertJsonPath('data.moderation_status', CommentModerationStatus::Hidden->value);

        $this->getJson('/api/v1/series/'.$series->uuid.'/comments')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->postJson('/api/v1/admin/comments/'.$commentUuid.'/approve')
            ->assertOk()
            ->assertJsonPath('data.moderation_status', CommentModerationStatus::Approved->value);

        $this->getJson('/api/v1/admin/comments')
            ->assertOk()
            ->assertJsonFragment(['uuid' => $commentUuid]);
    }

    public function test_watch_progress_supports_stale_version_guard(): void
    {
        [$user, $series] = $this->userAndSeries();
        $episode = $this->publishedEpisode($series, $user);

        Sanctum::actingAs($user);

        $first = $this->putJson('/api/v1/episodes/'.$episode->uuid.'/progress', [
            'position_seconds' => 30,
            'duration_seconds' => 120,
        ])->assertOk();

        $version = $first->json('data.progress_version');

        $this->putJson('/api/v1/episodes/'.$episode->uuid.'/progress', [
            'position_seconds' => 60,
            'duration_seconds' => 120,
            'progress_version' => $version,
        ])->assertOk()->assertJsonPath('data.position_seconds', 60);

        $stale = $this->putJson('/api/v1/episodes/'.$episode->uuid.'/progress', [
            'position_seconds' => 10,
            'duration_seconds' => 120,
            'progress_version' => 1,
        ])->assertOk();

        $this->assertSame(60, $stale->json('data.position_seconds'));

        $this->getJson('/api/v1/me/continue-watching')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    /**
     * @return array{0: User, 1: Series}
     */
    private function userAndSeries(): array
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $series = Series::query()->create([
            'title' => 'Engage Series',
            'slug' => 'engage-series-'.uniqid(),
            'publication_status' => PublicationStatus::Published,
            'release_status' => ReleaseStatus::Ongoing,
            'published_at' => now(),
            'free_episode_count' => 2,
            'like_count' => 0,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        return [$user, $series];
    }

    private function publishedEpisode(Series $series, User $user): Episode
    {
        return Episode::query()->create([
            'series_id' => $series->id,
            'episode_number' => 1,
            'title' => 'EP01',
            'duration_seconds' => 120,
            'video_processing_status' => VideoProcessingStatus::Ready,
            'bunny_video_id' => 'video-engage-1',
            'bunny_library_id' => 'lib',
            'publication_status' => PublicationStatus::Published,
            'display_order' => 1,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
    }
}
