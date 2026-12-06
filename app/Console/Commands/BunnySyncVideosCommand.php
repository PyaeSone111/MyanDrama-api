<?php

namespace App\Console\Commands;

use App\Enums\VideoProcessingStatus;
use App\Jobs\SyncBunnyVideoStatus;
use App\Models\Episode;
use Illuminate\Console\Command;

class BunnySyncVideosCommand extends Command
{
    protected $signature = 'bunny:sync-videos';

    protected $description = 'Queue Bunny Stream status synchronization for non-ready episodes';

    public function handle(): int
    {
        $query = Episode::query()
            ->whereNotNull('bunny_video_id')
            ->whereNotIn('video_processing_status', [
                VideoProcessingStatus::Ready->value,
                VideoProcessingStatus::Failed->value,
            ]);

        $count = 0;

        $query->orderBy('id')->chunkById(100, function ($episodes) use (&$count) {
            foreach ($episodes as $episode) {
                SyncBunnyVideoStatus::dispatch($episode->id);
                $count++;
            }
        });

        $this->info("Queued {$count} Bunny sync jobs.");

        return self::SUCCESS;
    }
}
