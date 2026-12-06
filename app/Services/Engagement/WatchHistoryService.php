<?php

namespace App\Services\Engagement;

use App\Enums\PublicationStatus;
use App\Models\Episode;
use App\Models\User;
use App\Models\WatchHistory;
use App\Services\Analytics\AnalyticsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WatchHistoryService
{
    public function __construct(
        private readonly AnalyticsService $analytics,
    ) {}

    /**
     * @param  array{position_seconds: int, duration_seconds?: int, progress_version?: int}  $data
     */
    public function upsertProgress(User $user, Episode $episode, array $data): WatchHistory
    {
        if ($episode->publication_status !== PublicationStatus::Published
            || $episode->series?->publication_status !== PublicationStatus::Published) {
            throw ValidationException::withMessages([
                'episode' => ['Episode is not available.'],
            ]);
        }

        $history = DB::transaction(function () use ($user, $episode, $data) {
            $history = WatchHistory::query()
                ->where('user_id', $user->id)
                ->where('episode_id', $episode->id)
                ->lockForUpdate()
                ->first();

            $incomingVersion = (int) ($data['progress_version'] ?? 0);
            $position = max(0, (int) $data['position_seconds']);
            $duration = max(
                (int) ($data['duration_seconds'] ?? 0),
                (int) ($episode->duration_seconds ?? 0),
            );

            if ($history && $incomingVersion > 0 && $incomingVersion < (int) $history->progress_version) {
                // Stale write — return current authoritative progress.
                return $history->loadMissing(['episode', 'series']);
            }

            $percentage = $duration > 0
                ? min(100, round(($position / $duration) * 100, 2))
                : 0;
            $completed = $percentage >= 90;

            if (! $history) {
                $history = WatchHistory::query()->create([
                    'user_id' => $user->id,
                    'series_id' => $episode->series_id,
                    'episode_id' => $episode->id,
                    'position_seconds' => $position,
                    'duration_seconds' => $duration,
                    'completion_percentage' => $percentage,
                    'is_completed' => $completed,
                    'first_watched_at' => now(),
                    'last_watched_at' => now(),
                    'progress_version' => 1,
                ]);

                return $history->load(['episode', 'series']);
            }

            $history->forceFill([
                'position_seconds' => $position,
                'duration_seconds' => $duration ?: $history->duration_seconds,
                'completion_percentage' => $percentage,
                'is_completed' => $completed || $history->is_completed,
                'last_watched_at' => now(),
                'progress_version' => ((int) $history->progress_version) + 1,
            ])->save();

            return $history->fresh()->load(['episode', 'series']);
        });

        $this->analytics->recordFromProgress(
            $user,
            $episode,
            (int) $history->position_seconds,
        );

        return $history;
    }

    public function getProgress(User $user, Episode $episode): ?WatchHistory
    {
        return WatchHistory::query()
            ->where('user_id', $user->id)
            ->where('episode_id', $episode->id)
            ->with(['episode', 'series'])
            ->first();
    }

    /**
     * @return list<WatchHistory>
     */
    public function history(User $user, int $limit = 50): array
    {
        return WatchHistory::query()
            ->where('user_id', $user->id)
            ->with(['episode.series', 'series'])
            ->latest('last_watched_at')
            ->limit($limit)
            ->get()
            ->all();
    }

    /**
     * @return list<WatchHistory>
     */
    public function continueWatching(User $user, int $limit = 20): array
    {
        return WatchHistory::query()
            ->where('user_id', $user->id)
            ->where('is_completed', false)
            ->where('position_seconds', '>', 0)
            ->with(['episode.series', 'series'])
            ->latest('last_watched_at')
            ->limit($limit)
            ->get()
            ->all();
    }

    public function clearAll(User $user): int
    {
        return WatchHistory::query()->where('user_id', $user->id)->delete();
    }

    public function deleteOne(User $user, int|string $id): void
    {
        WatchHistory::query()
            ->where('user_id', $user->id)
            ->where(function ($q) use ($id) {
                $q->where('id', $id);
            })
            ->delete();
    }
}
