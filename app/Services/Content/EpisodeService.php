<?php

namespace App\Services\Content;

use App\Enums\EpisodeAccessType;
use App\Enums\PublicationStatus;
use App\Enums\VideoProcessingStatus;
use App\Models\Episode;
use App\Models\Series;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EpisodeService
{
    public function __construct(
        private readonly AuditLogService $auditLogs,
        private readonly EpisodeAccessService $access,
    ) {}

    public function create(Series $series, array $data, $actor, Request $request): Episode
    {
        return DB::transaction(function () use ($series, $data, $actor, $request) {
            $number = (int) ($data['episode_number'] ?? $this->nextEpisodeNumber($series));

            $this->assertUniqueEpisodeNumber($series, $number);

            $episode = Episode::query()->create([
                'series_id' => $series->id,
                'episode_number' => $number,
                'title' => $data['title'] ?? 'Episode '.$number,
                'description' => $data['description'] ?? null,
                'thumbnail_path' => $data['thumbnail_path'] ?? null,
                'bunny_video_id' => $data['bunny_video_id'] ?? null,
                'bunny_library_id' => $data['bunny_library_id'] ?? null,
                'duration_seconds' => $data['duration_seconds'] ?? 0,
                'access_type' => $data['access_type'] ?? EpisodeAccessType::Inherit->value,
                'video_processing_status' => $data['video_processing_status'] ?? VideoProcessingStatus::Pending->value,
                'publication_status' => $data['publication_status'] ?? PublicationStatus::Draft->value,
                'release_date' => $data['release_date'] ?? null,
                'display_order' => $data['display_order'] ?? $number,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->auditLogs->record($actor, 'episode.created', $episode, [
                'series_id' => $series->id,
                'episode_number' => $number,
            ], $request);

            return $episode->load('series');
        });
    }

    /**
     * @param  list<array<string, mixed>>  $episodes
     * @return list<Episode>
     */
    public function bulkCreate(Series $series, array $episodes, $actor, Request $request): array
    {
        return DB::transaction(function () use ($series, $episodes, $actor, $request) {
            $created = [];

            foreach ($episodes as $payload) {
                $created[] = $this->create($series, $payload, $actor, $request);
            }

            $this->auditLogs->record($actor, 'episode.bulk_created', $series, [
                'count' => count($created),
            ], $request);

            return $created;
        });
    }

    public function update(Episode $episode, array $data, $actor, Request $request): Episode
    {
        return DB::transaction(function () use ($episode, $data, $actor, $request) {
            if (isset($data['episode_number'])) {
                $this->assertUniqueEpisodeNumber(
                    $episode->series,
                    (int) $data['episode_number'],
                    $episode->id,
                );
            }

            $episode->fill(collect($data)->only([
                'episode_number',
                'title',
                'description',
                'thumbnail_path',
                'bunny_video_id',
                'bunny_library_id',
                'duration_seconds',
                'access_type',
                'video_processing_status',
                'publication_status',
                'release_date',
                'display_order',
            ])->all());
            $episode->updated_by = $actor->id;
            $episode->save();

            $this->auditLogs->record($actor, 'episode.updated', $episode, [
                'fields' => array_keys($data),
            ], $request);

            return $episode->fresh()->load('series');
        });
    }

    public function publish(Episode $episode, $actor, Request $request): Episode
    {
        if (! $episode->isVideoReady()) {
            throw ValidationException::withMessages([
                'episode' => ['Episode video must be ready before publication.'],
            ]);
        }

        $episode->forceFill([
            'publication_status' => PublicationStatus::Published,
            'release_date' => $episode->release_date ?? now(),
            'updated_by' => $actor->id,
        ])->save();

        $this->auditLogs->record($actor, 'episode.published', $episode, [], $request);

        return $episode->fresh()->load('series');
    }

    public function unpublish(Episode $episode, $actor, Request $request): Episode
    {
        $episode->forceFill([
            'publication_status' => PublicationStatus::Unpublished,
            'updated_by' => $actor->id,
        ])->save();

        $this->auditLogs->record($actor, 'episode.unpublished', $episode, [], $request);

        return $episode->fresh()->load('series');
    }

    /**
     * @param  list<int|string>  $episodeIds
     */
    public function bulkPublish(array $episodeIds, $actor, Request $request): array
    {
        $episodes = Episode::query()->whereIn('id', $episodeIds)->orWhereIn('uuid', $episodeIds)->get();
        $published = [];

        foreach ($episodes as $episode) {
            $published[] = $this->publish($episode, $actor, $request);
        }

        return $published;
    }

    /**
     * Publish every ready, unpublished episode in a series.
     *
     * @return array{published: int, skipped: int}
     */
    public function publishAllInSeries(Series $series, $actor, Request $request): array
    {
        $published = 0;
        $skipped = 0;

        $series->episodes()
            ->orderBy('episode_number')
            ->each(function (Episode $episode) use ($actor, $request, &$published, &$skipped) {
                if ($episode->publication_status === PublicationStatus::Published) {
                    $skipped++;

                    return;
                }

                if (! $episode->isVideoReady()) {
                    $skipped++;

                    return;
                }

                $this->publish($episode, $actor, $request);
                $published++;
            });

        $this->auditLogs->record($actor, 'episode.publish_all', $series, [
            'published' => $published,
            'skipped' => $skipped,
        ], $request);

        return [
            'published' => $published,
            'skipped' => $skipped,
        ];
    }

    /**
     * @param  list<int|string>  $episodeIds
     */
    public function bulkAccess(array $episodeIds, string $accessType, $actor, Request $request): int
    {
        $access = EpisodeAccessType::from($accessType);

        $count = Episode::query()
            ->where(function ($q) use ($episodeIds) {
                $q->whereIn('id', $episodeIds)->orWhereIn('uuid', $episodeIds);
            })
            ->update([
                'access_type' => $access->value,
                'updated_by' => $actor->id,
                'updated_at' => now(),
            ]);

        $this->auditLogs->record($actor, 'episode.bulk_access', null, [
            'count' => $count,
            'access_type' => $access->value,
        ], $request);

        return $count;
    }

    public function delete(Episode $episode, $actor, Request $request): void
    {
        $episode->delete();
        $this->auditLogs->record($actor, 'episode.deleted', $episode, [], $request);
    }

    public function restore(Episode $episode, $actor, Request $request): Episode
    {
        $episode->restore();
        $this->auditLogs->record($actor, 'episode.restored', $episode, [], $request);

        return $episode->fresh()->load('series');
    }

    public function resolvedAccess(Episode $episode): string
    {
        return $this->access->resolveAccess($episode);
    }

    private function nextEpisodeNumber(Series $series): int
    {
        return ((int) $series->episodes()->max('episode_number')) + 1;
    }

    private function assertUniqueEpisodeNumber(Series $series, int $number, ?int $ignoreId = null): void
    {
        $exists = Episode::withTrashed()
            ->where('series_id', $series->id)
            ->where('episode_number', $number)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'episode_number' => ["Episode number {$number} already exists for this series."],
            ]);
        }
    }
}
