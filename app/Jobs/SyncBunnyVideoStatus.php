<?php

namespace App\Jobs;

use App\Models\Episode;
use App\Services\Streaming\VideoUploadService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncBunnyVideoStatus implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $episodeId,
    ) {}

    public function handle(VideoUploadService $uploads): void
    {
        $episode = Episode::query()->find($this->episodeId);

        if (! $episode || ! $episode->bunny_video_id) {
            return;
        }

        $uploads->syncEpisode($episode);
    }
}
