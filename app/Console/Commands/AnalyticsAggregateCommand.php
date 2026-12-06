<?php

namespace App\Console\Commands;

use App\Services\Analytics\AnalyticsService;
use Illuminate\Console\Command;

class AnalyticsAggregateCommand extends Command
{
    protected $signature = 'analytics:aggregate {--date=}';

    protected $description = 'Aggregate view events into daily content metrics and user activities';

    public function handle(AnalyticsService $analytics): int
    {
        $date = $this->option('date') ?: null;
        $result = $analytics->aggregateDaily($date);

        $this->info('Aggregated '.$result['date']);
        $this->line('Series metrics: '.$result['series_metrics']);
        $this->line('Episode metrics: '.$result['episode_metrics']);
        $this->line('User activities: '.$result['user_activities']);

        return self::SUCCESS;
    }
}
