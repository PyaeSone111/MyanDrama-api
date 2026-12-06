<?php

namespace App\Console\Commands;

use App\Services\Analytics\AnalyticsService;
use App\Services\Content\CatalogCache;
use Illuminate\Console\Command;

class AnalyticsRecalculateTrendingCommand extends Command
{
    protected $signature = 'analytics:recalculate-trending';

    protected $description = 'Recalculate series trending scores from recent qualified views';

    public function handle(AnalyticsService $analytics): int
    {
        $updated = $analytics->recalculateTrending();
        CatalogCache::forgetPublic();

        $this->info("Updated trending scores for {$updated} series.");

        return self::SUCCESS;
    }
}
