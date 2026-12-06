<?php

namespace App\Services\Analytics;

use App\Models\DailyContentMetric;
use App\Models\DailyUserActivity;
use App\Models\Episode;
use App\Models\Favourite;
use App\Models\Like;
use App\Models\Series;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\ViewEvent;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

class AnalyticsService
{
    public function qualifiedViewSeconds(): int
    {
        $setting = SystemSetting::query()->where('key', 'analytics.qualified_view_seconds')->value('value');
        if (is_array($setting) && isset($setting['seconds'])) {
            return max(1, (int) $setting['seconds']);
        }

        return max(1, (int) config('myandrama.analytics.qualified_view_seconds', 10));
    }

    public function retentionDays(): int
    {
        $setting = SystemSetting::query()->where('key', 'analytics.retention_days')->value('value');
        if (is_array($setting) && isset($setting['days'])) {
            return max(7, (int) $setting['days']);
        }

        return max(7, (int) config('myandrama.analytics.retention_days', 90));
    }

    /**
     * Upsert a daily view event from watch progress. Idempotent for refresh spam.
     */
    public function recordFromProgress(User $user, Episode $episode, int $watchedSeconds): ViewEvent
    {
        $episode->loadMissing('series');
        $watchedSeconds = max(0, $watchedSeconds);
        $threshold = $this->qualifiedViewSeconds();
        $day = now()->toDateString();
        $sessionKey = 'u'.$user->id.':e'.$episode->id.':'.$day;

        return DB::transaction(function () use ($user, $episode, $watchedSeconds, $threshold, $sessionKey) {
            $event = ViewEvent::query()
                ->where('session_key', $sessionKey)
                ->lockForUpdate()
                ->first();

            $wasQualified = (bool) ($event?->is_qualified);

            if (! $event) {
                $event = ViewEvent::query()->create([
                    'user_id' => $user->id,
                    'series_id' => $episode->series_id,
                    'episode_id' => $episode->id,
                    'session_key' => $sessionKey,
                    'is_qualified' => $watchedSeconds >= $threshold,
                    'watched_seconds' => $watchedSeconds,
                    'viewed_at' => now(),
                ]);
            } else {
                $event->forceFill([
                    'watched_seconds' => max((int) $event->watched_seconds, $watchedSeconds),
                    'is_qualified' => $event->is_qualified || $watchedSeconds >= $threshold,
                    'viewed_at' => now(),
                ])->save();
            }

            if (! $wasQualified && $event->is_qualified) {
                Episode::query()->whereKey($episode->id)->increment('view_count');
                Series::query()->whereKey($episode->series_id)->increment('view_count');
            }

            return $event->fresh();
        });
    }

    public function aggregateDaily(?CarbonInterface $date = null): array
    {
        $day = Carbon::parse($date ?? now())->toDateString();

        $events = ViewEvent::query()
            ->whereDate('viewed_at', $day)
            ->get();

        $seriesBuckets = [];
        $episodeBuckets = [];
        $userBuckets = [];

        foreach ($events as $event) {
            $seriesKey = $event->series_id;
            $episodeKey = $event->episode_id;
            $userKey = $event->user_id;

            $seriesBuckets[$seriesKey] ??= [
                'qualified_views' => 0,
                'watch_time_seconds' => 0,
            ];
            $episodeBuckets[$episodeKey] ??= [
                'qualified_views' => 0,
                'watch_time_seconds' => 0,
                'series_id' => $event->series_id,
            ];

            $seriesBuckets[$seriesKey]['watch_time_seconds'] += (int) $event->watched_seconds;
            $episodeBuckets[$episodeKey]['watch_time_seconds'] += (int) $event->watched_seconds;

            if ($event->is_qualified) {
                $seriesBuckets[$seriesKey]['qualified_views']++;
                $episodeBuckets[$episodeKey]['qualified_views']++;
            }

            if ($userKey) {
                $userBuckets[$userKey] ??= [
                    'watch_time_seconds' => 0,
                    'episodes' => [],
                ];
                $userBuckets[$userKey]['watch_time_seconds'] += (int) $event->watched_seconds;
                $userBuckets[$userKey]['episodes'][$event->episode_id] = true;
            }
        }

        $likesBySeries = Like::query()
            ->where('likeable_type', 'series')
            ->whereDate('created_at', $day)
            ->selectRaw('likeable_id, count(*) as aggregate')
            ->groupBy('likeable_id')
            ->pluck('aggregate', 'likeable_id');

        $favouritesBySeries = Favourite::query()
            ->where('favouritable_type', 'series')
            ->whereDate('created_at', $day)
            ->selectRaw('favouritable_id, count(*) as aggregate')
            ->groupBy('favouritable_id')
            ->pluck('aggregate', 'favouritable_id');

        foreach ($seriesBuckets as $seriesId => $bucket) {
            DailyContentMetric::query()->updateOrCreate(
                [
                    'metric_date' => $day,
                    'content_type' => 'series',
                    'content_id' => $seriesId,
                ],
                [
                    'qualified_views' => $bucket['qualified_views'],
                    'watch_time_seconds' => $bucket['watch_time_seconds'],
                    'likes' => (int) ($likesBySeries[$seriesId] ?? 0),
                    'favourites' => (int) ($favouritesBySeries[$seriesId] ?? 0),
                    'saves' => 0,
                    'comments' => 0,
                ],
            );
        }

        foreach ($episodeBuckets as $episodeId => $bucket) {
            DailyContentMetric::query()->updateOrCreate(
                [
                    'metric_date' => $day,
                    'content_type' => 'episode',
                    'content_id' => $episodeId,
                ],
                [
                    'qualified_views' => $bucket['qualified_views'],
                    'watch_time_seconds' => $bucket['watch_time_seconds'],
                    'likes' => 0,
                    'favourites' => 0,
                    'saves' => 0,
                    'comments' => 0,
                ],
            );
        }

        foreach ($userBuckets as $userId => $bucket) {
            DailyUserActivity::query()->updateOrCreate(
                [
                    'activity_date' => $day,
                    'user_id' => $userId,
                ],
                [
                    'sessions_count' => 1,
                    'watch_time_seconds' => $bucket['watch_time_seconds'],
                    'episodes_watched' => count($bucket['episodes']),
                ],
            );
        }

        return [
            'date' => $day,
            'series_metrics' => count($seriesBuckets),
            'episode_metrics' => count($episodeBuckets),
            'user_activities' => count($userBuckets),
        ];
    }

    public function recalculateTrending(?int $windowDays = null): int
    {
        $window = $windowDays ?? (int) config('myandrama.analytics.trending_window_days', 7);
        $since = now()->subDays($window)->startOfDay();

        $qualified = ViewEvent::query()
            ->where('is_qualified', true)
            ->where('viewed_at', '>=', $since)
            ->selectRaw('series_id, count(*) as aggregate')
            ->groupBy('series_id')
            ->pluck('aggregate', 'series_id');

        $updated = 0;

        Series::query()
            ->where('trending_override', false)
            ->orderBy('id')
            ->chunkById(100, function ($seriesChunk) use ($qualified, &$updated) {
                foreach ($seriesChunk as $series) {
                    $views7d = (int) ($qualified[$series->id] ?? 0);
                    $daysSincePublish = $series->published_at
                        ? max(0, $series->published_at->diffInDays(now()))
                        : 30;
                    $recencyBoost = max(0, 14 - min(14, $daysSincePublish));

                    $score = ($views7d * 3.0)
                        + ((int) $series->like_count * 1.0)
                        + $recencyBoost;

                    $series->forceFill([
                        'trending_score' => round($score, 4),
                    ])->save();

                    $updated++;
                }
            });

        return $updated;
    }

    public function purgeExpired(): array
    {
        $cutoff = now()->subDays($this->retentionDays())->startOfDay();

        $events = ViewEvent::query()->where('viewed_at', '<', $cutoff)->delete();
        $metrics = DailyContentMetric::query()->where('metric_date', '<', $cutoff->toDateString())->delete();
        $activities = DailyUserActivity::query()->where('activity_date', '<', $cutoff->toDateString())->delete();

        return [
            'cutoff' => $cutoff->toDateString(),
            'view_events_deleted' => $events,
            'daily_metrics_deleted' => $metrics,
            'daily_activities_deleted' => $activities,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function adminSummary(int $days = 7): array
    {
        $days = max(1, min(90, $days));
        $since = now()->subDays($days - 1)->startOfDay();

        $qualifiedViews = ViewEvent::query()
            ->where('is_qualified', true)
            ->where('viewed_at', '>=', $since)
            ->count();

        $watchTime = (int) ViewEvent::query()
            ->where('viewed_at', '>=', $since)
            ->sum('watched_seconds');

        $activeViewers = (int) ViewEvent::query()
            ->where('viewed_at', '>=', $since)
            ->whereNotNull('user_id')
            ->selectRaw('count(distinct user_id) as aggregate')
            ->value('aggregate');

        $topSeries = DailyContentMetric::query()
            ->where('content_type', 'series')
            ->where('metric_date', '>=', $since->toDateString())
            ->selectRaw('content_id, sum(qualified_views) as views, sum(watch_time_seconds) as watch_time')
            ->groupBy('content_id')
            ->orderByDesc('views')
            ->limit(10)
            ->get()
            ->map(function ($row) {
                $series = Series::query()->find($row->content_id);

                return [
                    'series_uuid' => $series?->uuid,
                    'title' => $series?->title ?? 'Unknown',
                    'qualified_views' => (int) $row->views,
                    'watch_time_seconds' => (int) $row->watch_time,
                ];
            })
            ->values()
            ->all();

        $daily = DailyContentMetric::query()
            ->where('content_type', 'series')
            ->where('metric_date', '>=', $since->toDateString())
            ->selectRaw('metric_date, sum(qualified_views) as views, sum(watch_time_seconds) as watch_time')
            ->groupBy('metric_date')
            ->orderBy('metric_date')
            ->get()
            ->map(fn ($row) => [
                'date' => Carbon::parse($row->metric_date)->toDateString(),
                'qualified_views' => (int) $row->views,
                'watch_time_seconds' => (int) $row->watch_time,
            ])
            ->all();

        return [
            'window_days' => $days,
            'qualified_views' => $qualifiedViews,
            'watch_time_seconds' => $watchTime,
            'active_viewers' => $activeViewers,
            'top_series' => $topSeries,
            'daily' => $daily,
        ];
    }
}
