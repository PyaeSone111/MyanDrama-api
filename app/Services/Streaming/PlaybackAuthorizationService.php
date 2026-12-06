<?php

namespace App\Services\Streaming;

use App\Enums\PublicationStatus;
use App\Models\Episode;
use App\Models\User;
use App\Services\Content\EpisodeAccessService;
use App\Services\Subscription\SubscriptionEntitlementService;
use App\Services\Streaming\Contracts\StreamingProvider;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class PlaybackAuthorizationService
{
    public function __construct(
        private readonly StreamingProvider $provider,
        private readonly EpisodeAccessService $access,
        private readonly SubscriptionEntitlementService $entitlements,
    ) {}

    public function authorize(?User $user, Episode $episode): JsonResponse
    {
        if ($episode->publication_status !== PublicationStatus::Published) {
            return ApiResponse::error('episode_unpublished', 'Episode is not published.', 404);
        }

        $series = $episode->series;

        if (! $series || $series->publication_status !== PublicationStatus::Published) {
            return ApiResponse::error('series_unpublished', 'Series is not published.', 404);
        }

        if (! $episode->isVideoReady() || ! $episode->bunny_video_id) {
            return ApiResponse::error('media_not_ready', 'Episode media is not ready.', 409);
        }

        if ($user?->isSuspended()) {
            return ApiResponse::error('account_suspended', 'Suspended users cannot obtain playback authorization.', 403);
        }

        $resolvedAccess = $this->access->resolveAccess($episode, $series);
        $maxExpiresAtUnix = null;

        if ($resolvedAccess === 'premium') {
            if (! $user) {
                return ApiResponse::error('login_required', 'Login required for premium episodes.', 401);
            }

            $active = $this->entitlements->activeSubscriptionFor($user);

            if (! $active) {
                return ApiResponse::error(
                    'premium_required',
                    'An active premium subscription is required.',
                    403,
                    [
                        'resolved_access' => 'premium',
                        'is_premium' => false,
                    ],
                );
            }

            $maxExpiresAtUnix = $active->ends_at->getTimestamp();
        }

        $ttl = (int) config('services.bunny_stream.playback_ttl', 300);

        try {
            $session = $this->provider->createPlaybackSession(
                $episode->bunny_video_id,
                $ttl,
                $maxExpiresAtUnix,
            );
        } catch (RuntimeException $exception) {
            return ApiResponse::error('playback_unavailable', $exception->getMessage(), 503);
        }

        $episode->loadMissing('subtitles');

        $subtitles = $episode->subtitles
            ->filter(fn ($track) => filled($track->file_path))
            ->map(fn ($track) => [
                'language' => $track->language,
                'label' => $track->label,
                'format' => $track->format,
                'file_url' => str_starts_with((string) $track->file_path, 'http')
                    ? $track->file_path
                    : url('/api/v1/subtitle-files/'.$track->uuid),
                'is_default' => (bool) $track->is_default,
            ])
            ->values()
            ->all();

        return ApiResponse::data([
            'episode_id' => $episode->uuid,
            'series_slug' => $series->slug,
            'resolved_access' => $resolvedAccess,
            'content_type' => 'hls',
            'hls_url' => $session['hls_url'],
            'embed_url' => $session['embed_url'],
            'expires_at' => $session['expires_at'],
            'subtitles' => $subtitles,
            // Never return API keys or permanent unprotected MP4 URLs.
        ]);
    }
}
