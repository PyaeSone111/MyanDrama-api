<?php

namespace App\Services\Streaming;

use App\Models\Episode;
use App\Models\VideoWebhookEvent;
use App\Services\Streaming\Contracts\StreamingProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BunnyWebhookService
{
    public function __construct(
        private readonly StreamingProvider $provider,
        private readonly VideoUploadService $uploads,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(array $payload, ?string $providedSecret = null): VideoWebhookEvent
    {
        $configuredSecret = (string) config('services.bunny_stream.webhook_secret');

        if ($configuredSecret !== '' && ! hash_equals($configuredSecret, (string) $providedSecret)) {
            abort(401, 'Invalid webhook secret.');
        }

        $eventId = (string) ($payload['EventId'] ?? $payload['eventId'] ?? $payload['id'] ?? '');
        $eventType = (string) ($payload['Status'] ?? $payload['VideoLibraryId'] ?? $payload['eventType'] ?? 'unknown');
        $videoId = (string) ($payload['VideoGuid'] ?? $payload['videoGuid'] ?? $payload['guid'] ?? '');

        if ($eventId === '') {
            $eventId = hash('sha256', json_encode($payload));
        }

        return DB::transaction(function () use ($payload, $eventId, $eventType, $videoId) {
            $existing = VideoWebhookEvent::query()
                ->where('provider', 'bunny_stream')
                ->where('event_id', $eventId)
                ->lockForUpdate()
                ->first();

            if ($existing && $existing->status === 'processed') {
                return $existing;
            }

            $event = $existing ?: VideoWebhookEvent::query()->create([
                'provider' => 'bunny_stream',
                'event_id' => $eventId,
                'event_type' => (string) $eventType,
                'bunny_video_id' => $videoId ?: null,
                'payload' => $payload,
                'status' => 'received',
            ]);

            if ($videoId !== '') {
                // Reconcile against trusted provider metadata before applying state.
                $details = $this->provider->getVideo($videoId);
                $episodes = Episode::query()->where('bunny_video_id', $videoId)->get();

                foreach ($episodes as $episode) {
                    $this->uploads->syncEpisode($episode);
                    Log::info('bunny.webhook.synced', [
                        'episode_id' => $episode->id,
                        'status' => $details['status'],
                    ]);
                }
            }

            $event->forceFill([
                'status' => 'processed',
                'processed_at' => now(),
                'event_type' => (string) $eventType,
                'bunny_video_id' => $videoId ?: $event->bunny_video_id,
            ])->save();

            return $event->fresh();
        });
    }
}
