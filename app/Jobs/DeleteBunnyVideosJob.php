<?php

namespace App\Jobs;

use App\Services\Streaming\Contracts\StreamingProvider;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class DeleteBunnyVideosJob implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $videoIds
     */
    public function __construct(
        public readonly array $videoIds,
    ) {}

    public function handle(StreamingProvider $provider): void
    {
        foreach (array_values(array_unique(array_filter($this->videoIds))) as $videoId) {
            try {
                $provider->deleteVideo($videoId);
            } catch (\Throwable $exception) {
                Log::warning('bunny.video_delete_failed', [
                    'video_id' => $videoId,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }
}
