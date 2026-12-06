<?php

namespace App\Services\Content;

use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BulkImportService
{
    public function __construct(
        private readonly SeriesService $series,
        private readonly EpisodeService $episodes,
        private readonly AuditLogService $auditLogs,
    ) {}

    /**
     * Create many series + episode rows (metadata only). Video bytes stay browser → Bunny.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array{client_key: string, series: \App\Models\Series, episodes: list<array{client_key: string, episode: \App\Models\Episode}>}>
     */
    public function importSeriesWithEpisodes(array $items, $actor, Request $request): array
    {
        $this->assertUniqueClientKeys($items);

        return DB::transaction(function () use ($items, $actor, $request) {
            $results = [];
            $episodeCount = 0;

            foreach ($items as $item) {
                $seriesClientKey = (string) $item['client_key'];
                $episodesPayload = $item['episodes'] ?? [];
                unset($item['client_key'], $item['episodes']);

                if (! isset($item['expected_total_episodes'])) {
                    $item['expected_total_episodes'] = count($episodesPayload);
                }

                $series = $this->series->create($item, $actor, $request);
                $episodeResults = [];

                foreach ($episodesPayload as $episodePayload) {
                    $episodeClientKey = (string) $episodePayload['client_key'];
                    unset($episodePayload['client_key']);

                    if (empty($episodePayload['title'])) {
                        $episodePayload['title'] = 'Episode '.(int) $episodePayload['episode_number'];
                    }

                    $episode = $this->episodes->create($series, $episodePayload, $actor, $request);
                    $episodeResults[] = [
                        'client_key' => $episodeClientKey,
                        'episode' => $episode,
                    ];
                    $episodeCount++;
                }

                $results[] = [
                    'client_key' => $seriesClientKey,
                    'series' => $series,
                    'episodes' => $episodeResults,
                ];
            }

            $this->auditLogs->record($actor, 'bulk_import.series_episodes', null, [
                'series_count' => count($results),
                'episode_count' => $episodeCount,
            ], $request);

            return $results;
        });
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function assertUniqueClientKeys(array $items): void
    {
        $seriesKeys = [];
        $episodeKeys = [];

        foreach ($items as $index => $item) {
            $seriesKey = (string) ($item['client_key'] ?? '');
            if ($seriesKey === '' || isset($seriesKeys[$seriesKey])) {
                throw ValidationException::withMessages([
                    "items.$index.client_key" => ['Each series client_key must be present and unique.'],
                ]);
            }
            $seriesKeys[$seriesKey] = true;

            $seenNumbers = [];
            foreach ($item['episodes'] ?? [] as $episodeIndex => $episode) {
                $episodeKey = (string) ($episode['client_key'] ?? '');
                if ($episodeKey === '' || isset($episodeKeys[$episodeKey])) {
                    throw ValidationException::withMessages([
                        "items.$index.episodes.$episodeIndex.client_key" => ['Each episode client_key must be present and unique.'],
                    ]);
                }
                $episodeKeys[$episodeKey] = true;

                $number = (int) ($episode['episode_number'] ?? 0);
                if (isset($seenNumbers[$number])) {
                    throw ValidationException::withMessages([
                        "items.$index.episodes.$episodeIndex.episode_number" => ['Duplicate episode_number within the same series.'],
                    ]);
                }
                $seenNumbers[$number] = true;
            }
        }
    }
}
