<?php

namespace App\Console\Commands;

use App\Services\Analytics\AnalyticsService;
use Illuminate\Console\Command;

class AnalyticsPurgeCommand extends Command
{
    protected $signature = 'analytics:purge';

    protected $description = 'Delete analytics records older than the configured retention window';

    public function handle(AnalyticsService $analytics): int
    {
        $result = $analytics->purgeExpired();

        $this->info('Purged analytics before '.$result['cutoff']);
        $this->line('View events: '.$result['view_events_deleted']);
        $this->line('Daily metrics: '.$result['daily_metrics_deleted']);
        $this->line('Daily activities: '.$result['daily_activities_deleted']);

        return self::SUCCESS;
    }
}
