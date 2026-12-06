<?php

namespace Tests\Feature;

use App\Enums\EpisodeAccessType;
use App\Enums\PublicationStatus;
use App\Enums\ReleaseStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\VideoProcessingStatus;
use App\Models\Episode;
use App\Models\Series;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\UserSubscription;
use App\Models\VideoWebhookEvent;
use App\Services\Streaming\FakeStreamingProvider;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlaybackApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(SubscriptionPlanSeeder::class);
    }

    public function test_guest_can_authorize_free_episode_playback(): void
    {
        $admin = $this->admin();
        $series = $this->publishedSeries($admin, freeCount: 2);
        $episode = $this->publishedEpisode($series, $admin, 1, ready: true);

        $this->postJson('/api/v1/episodes/'.$episode->uuid.'/playback')
            ->assertOk()
            ->assertJsonPath('data.resolved_access', 'free')
            ->assertJsonStructure([
                'data' => ['hls_url', 'embed_url', 'expires_at', 'content_type'],
            ])
            ->assertJsonMissing(['api_key'])
            ->assertJsonMissing(['AccessKey']);
    }

    public function test_guest_cannot_authorize_premium_episode_playback(): void
    {
        $admin = $this->admin();
        $series = $this->publishedSeries($admin, freeCount: 1);
        $episode = $this->publishedEpisode($series, $admin, 3, ready: true);

        $this->postJson('/api/v1/episodes/'.$episode->uuid.'/playback')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'login_required');
    }

    public function test_normal_user_cannot_authorize_premium_playback(): void
    {
        $admin = $this->admin();
        $user = $this->user();
        $series = $this->publishedSeries($admin, freeCount: 1);
        $episode = $this->publishedEpisode($series, $admin, 3, ready: true);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/episodes/'.$episode->uuid.'/playback')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'premium_required');
    }

    public function test_active_premium_user_can_authorize_premium_playback(): void
    {
        $admin = $this->admin();
        $user = $this->user();
        $this->giveActiveSubscription($user);

        $series = $this->publishedSeries($admin, freeCount: 1);
        $episode = $this->publishedEpisode($series, $admin, 3, ready: true);

        Sanctum::actingAs($user);

        $list = $this->getJson('/api/v1/series/'.$series->slug.'/episodes')->assertOk();
        $episodes = $list->json('data.data') ?? $list->json('data');
        $this->assertIsArray($episodes);
        $this->assertNotEmpty($episodes);
        foreach ($episodes as $row) {
            $this->assertFalse($row['is_locked'] ?? true, 'Premium viewer should not see locks');
        }

        $this->getJson('/api/v1/episodes/'.$episode->uuid)
            ->assertOk()
            ->assertJsonPath('data.is_locked', false);

        $this->postJson('/api/v1/episodes/'.$episode->uuid.'/playback')
            ->assertOk()
            ->assertJsonPath('data.resolved_access', 'premium')
            ->assertJsonPath('data.content_type', 'hls');
    }

    public function test_expired_and_revoked_subscriptions_cannot_authorize_premium_playback(): void
    {
        $admin = $this->admin();
        $user = $this->user();
        $series = $this->publishedSeries($admin, freeCount: 0);
        $episode = $this->publishedEpisode($series, $admin, 1, ready: true, access: EpisodeAccessType::Premium);

        $plan = SubscriptionPlan::query()->where('slug', 'monthly')->firstOrFail();

        UserSubscription::query()->create([
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'assigned_by' => $admin->id,
            'status' => SubscriptionStatus::Expired,
            'starts_at' => now()->subMonths(2),
            'ends_at' => now()->subDay(),
            'activated_at' => now()->subMonths(2),
        ]);

        Sanctum::actingAs($user);
        $this->postJson('/api/v1/episodes/'.$episode->uuid.'/playback')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'premium_required');

        UserSubscription::query()->where('user_id', $user->id)->delete();

        UserSubscription::query()->create([
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'assigned_by' => $admin->id,
            'status' => SubscriptionStatus::Revoked,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'activated_at' => now()->subDay(),
            'revoked_at' => now(),
        ]);

        $this->postJson('/api/v1/episodes/'.$episode->uuid.'/playback')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'premium_required');
    }

    public function test_unpublished_or_unready_episodes_are_not_playable(): void
    {
        $admin = $this->admin();
        $series = $this->publishedSeries($admin);
        $draft = $this->publishedEpisode($series, $admin, 1, ready: true, published: false);
        $unready = $this->publishedEpisode($series, $admin, 2, ready: false, published: true);

        $this->postJson('/api/v1/episodes/'.$draft->uuid.'/playback')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'episode_unpublished');

        $this->postJson('/api/v1/episodes/'.$unready->uuid.'/playback')
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'media_not_ready');
    }

    public function test_suspended_user_cannot_obtain_playback_authorization(): void
    {
        $admin = $this->admin();
        $user = User::factory()->suspended()->create();
        $user->assignRole('user');

        $series = $this->publishedSeries($admin, freeCount: 3);
        $episode = $this->publishedEpisode($series, $admin, 1, ready: true);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/episodes/'.$episode->uuid.'/playback')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'account_suspended');
    }

    public function test_admin_can_begin_upload_and_sync_episode_video(): void
    {
        $admin = $this->admin();
        Sanctum::actingAs($admin);

        $series = $this->publishedSeries($admin);
        $episode = $this->publishedEpisode($series, $admin, 1, ready: false, published: false);

        $begin = $this->postJson('/api/v1/admin/episodes/'.$episode->uuid.'/upload', [
            'original_filename' => 'ep01.mp4',
        ])->assertCreated()
            ->assertJsonStructure([
                'data' => [
                    'credentials' => [
                        'endpoint',
                        'authorization_signature',
                        'authorization_expire',
                        'headers',
                        'upload_uuid',
                    ],
                    'upload' => ['uuid', 'status'],
                ],
            ]);

        $this->assertStringNotContainsString('BUNNY_STREAM_API_KEY', json_encode($begin->json()));
        $videoId = $begin->json('data.credentials.video_id');

        /** @var FakeStreamingProvider $provider */
        $provider = app(FakeStreamingProvider::class);
        $provider->markReady($videoId, 180);

        $this->postJson('/api/v1/admin/episodes/'.$episode->uuid.'/sync')
            ->assertOk()
            ->assertJsonPath('data.video_processing_status', VideoProcessingStatus::Ready->value)
            ->assertJsonPath('data.duration_seconds', 180);
    }

    public function test_admin_can_import_existing_bunny_video(): void
    {
        $admin = $this->admin();
        Sanctum::actingAs($admin);

        $series = $this->publishedSeries($admin);
        $episode = $this->publishedEpisode($series, $admin, 1, ready: false, published: false);

        $this->postJson('/api/v1/admin/episodes/'.$episode->uuid.'/import-video', [
            'bunny_video_id' => 'imported-video-123',
        ])->assertOk()
            ->assertJsonPath('data.bunny_video_id', 'imported-video-123')
            ->assertJsonPath('data.video_processing_status', VideoProcessingStatus::Ready->value);
    }

    public function test_bunny_webhook_is_idempotent_and_syncs_episode(): void
    {
        config(['services.bunny_stream.webhook_secret' => 'test-secret']);

        $admin = $this->admin();
        $series = $this->publishedSeries($admin);
        $episode = $this->publishedEpisode($series, $admin, 1, ready: false, published: false);
        $episode->forceFill([
            'bunny_video_id' => 'webhook-video-1',
            'bunny_library_id' => 'fake-library',
            'video_processing_status' => VideoProcessingStatus::Processing,
        ])->save();

        /** @var FakeStreamingProvider $provider */
        $provider = app(FakeStreamingProvider::class);
        $provider->markReady('webhook-video-1', 95);

        $payload = [
            'EventId' => 'evt-1',
            'Status' => 4,
            'VideoGuid' => 'webhook-video-1',
        ];

        $this->postJson('/api/v1/webhooks/bunny-stream?secret=test-secret', $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'processed');

        $this->postJson('/api/v1/webhooks/bunny-stream?secret=test-secret', $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'processed');

        $this->assertSame(1, VideoWebhookEvent::query()->count());
        $this->assertSame(
            VideoProcessingStatus::Ready,
            $episode->fresh()->video_processing_status,
        );
    }

    public function test_webhook_rejects_invalid_secret(): void
    {
        config(['services.bunny_stream.webhook_secret' => 'expected']);

        $this->postJson('/api/v1/webhooks/bunny-stream?secret=wrong', [
            'EventId' => 'evt-x',
        ])->assertUnauthorized();
    }

    public function test_admin_can_manage_subtitles_and_sync_from_provider(): void
    {
        $admin = $this->admin();
        Sanctum::actingAs($admin);

        $series = $this->publishedSeries($admin);
        $episode = $this->publishedEpisode($series, $admin, 1, ready: true);

        $this->postJson('/api/v1/admin/episodes/'.$episode->uuid.'/subtitles', [
            'language' => 'en',
            'label' => 'English',
            'is_default' => true,
        ])->assertCreated()
            ->assertJsonPath('data.language', 'en');

        $this->postJson('/api/v1/admin/episodes/'.$episode->uuid.'/subtitles/sync')
            ->assertOk()
            ->assertJsonFragment(['language' => 'my']);

        $this->getJson('/api/v1/admin/episodes/'.$episode->uuid.'/subtitles')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_admin_can_upload_replace_and_edit_srt_subtitles(): void
    {
        Storage::fake('public');

        $admin = $this->admin();
        Sanctum::actingAs($admin);

        $series = $this->publishedSeries($admin);
        $episode = $this->publishedEpisode($series, $admin, 1, ready: true);

        $srt = "1\n00:00:01,000 --> 00:00:02,000\nHello\n";
        $file = UploadedFile::fake()->createWithContent('en.srt', $srt);

        $upload = $this->post('/api/v1/admin/episodes/'.$episode->uuid.'/subtitles/upload', [
            'language' => 'en',
            'is_default' => 1,
            'file' => $file,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.language', 'en')
            ->assertJsonPath('data.format', 'srt');

        $subtitleUuid = $upload->json('data.uuid');
        $this->assertNotEmpty($subtitleUuid);

        Storage::disk('public')->assertExists('subtitles/'.$episode->uuid.'/en.srt');

        $myFile = UploadedFile::fake()->createWithContent(
            'my.srt',
            "1\n00:00:01,000 --> 00:00:02,000\nမင်္ဂလာပါ\n",
        );

        $this->post('/api/v1/admin/episodes/'.$episode->uuid.'/subtitles/upload', [
            'language' => 'my',
            'file' => $myFile,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.language', 'my');

        $this->getJson('/api/v1/admin/subtitles/'.$subtitleUuid.'/content')
            ->assertOk()
            ->assertJsonPath('data.content', $srt);

        $updated = "1\n00:00:01,000 --> 00:00:03,000\nHello world\n";
        $this->putJson('/api/v1/admin/subtitles/'.$subtitleUuid.'/content', [
            'content' => $updated,
        ])->assertOk();

        $this->assertSame(
            rtrim($updated),
            rtrim((string) Storage::disk('public')->get('subtitles/'.$episode->uuid.'/en.srt')),
        );

        $replace = UploadedFile::fake()->createWithContent(
            'en.srt',
            "1\n00:00:01,000 --> 00:00:02,000\nReplaced\n",
        );

        $this->post('/api/v1/admin/episodes/'.$episode->uuid.'/subtitles/upload', [
            'language' => 'en',
            'file' => $replace,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.uuid', $subtitleUuid);

        $this->getJson('/api/v1/admin/episodes/'.$episode->uuid.'/subtitles')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->postJson('/api/v1/episodes/'.$episode->uuid.'/playback')
            ->assertOk()
            ->assertJsonCount(2, 'data.subtitles')
            ->assertJsonMissingPath('data.subtitles.0.provider_track_id');

        $this->get('/api/v1/subtitle-files/'.$subtitleUuid)
            ->assertOk()
            ->assertHeader('Content-Type', 'text/vtt; charset=UTF-8');

        $this->getJson('/api/v1/admin/subtitle-languages')
            ->assertOk()
            ->assertJsonFragment(['code' => 'my']);
    }

    public function test_admin_bunny_video_list_and_sync_queue(): void
    {
        $admin = $this->admin();
        Sanctum::actingAs($admin);

        $series = $this->publishedSeries($admin);
        $this->publishedEpisode($series, $admin, 1, ready: true);

        $pending = $this->publishedEpisode($series, $admin, 2, ready: false, published: false);
        $pending->forceFill([
            'bunny_video_id' => 'pending-video',
            'bunny_library_id' => 'fake-library',
            'video_processing_status' => VideoProcessingStatus::Processing,
        ])->save();

        $this->getJson('/api/v1/admin/bunny/videos')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->postJson('/api/v1/admin/bunny/sync')
            ->assertOk()
            ->assertJsonPath('data.queued', 1);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function user(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    private function giveActiveSubscription(User $user): void
    {
        $plan = SubscriptionPlan::query()->where('slug', 'monthly')->firstOrFail();

        UserSubscription::query()->create([
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'status' => SubscriptionStatus::Active,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'activated_at' => now()->subDay(),
        ]);
    }

    private function publishedSeries(User $admin, int $freeCount = 3): Series
    {
        return Series::query()->create([
            'title' => 'Playback Series '.$freeCount,
            'slug' => 'playback-series-'.$freeCount.'-'.uniqid(),
            'free_episode_count' => $freeCount,
            'expected_total_episodes' => 10,
            'publication_status' => PublicationStatus::Published,
            'release_status' => ReleaseStatus::Ongoing,
            'published_at' => now(),
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);
    }

    private function publishedEpisode(
        Series $series,
        User $admin,
        int $number,
        bool $ready = true,
        bool $published = true,
        EpisodeAccessType $access = EpisodeAccessType::Inherit,
    ): Episode {
        return Episode::query()->create([
            'series_id' => $series->id,
            'episode_number' => $number,
            'title' => 'Episode '.$number,
            'access_type' => $access,
            'video_processing_status' => $ready ? VideoProcessingStatus::Ready : VideoProcessingStatus::Pending,
            'bunny_video_id' => $ready ? 'video-'.$series->id.'-'.$number : null,
            'bunny_library_id' => $ready ? 'fake-library' : null,
            'duration_seconds' => $ready ? 120 : 0,
            'publication_status' => $published ? PublicationStatus::Published : PublicationStatus::Draft,
            'display_order' => $number,
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);
    }
}
