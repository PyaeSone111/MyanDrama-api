<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkImportSeriesRequest;
use App\Http\Resources\EpisodeResource;
use App\Http\Resources\SeriesResource;
use App\Services\Content\BulkImportService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class BulkImportController extends Controller
{
    public function __construct(private readonly BulkImportService $imports) {}

    public function series(BulkImportSeriesRequest $request): JsonResponse
    {
        $imported = $this->imports->importSeriesWithEpisodes(
            $request->validated('items'),
            $request->user(),
            $request,
        );

        $payload = array_map(static function (array $row) {
            return [
                'client_key' => $row['client_key'],
                'series' => (new SeriesResource($row['series']))->resolve(),
                'episodes' => array_map(static function (array $episodeRow) {
                    return [
                        'client_key' => $episodeRow['client_key'],
                        'episode' => (new EpisodeResource($episodeRow['episode']))->resolve(),
                    ];
                }, $row['episodes']),
            ];
        }, $imported);

        return ApiResponse::data($payload, 201);
    }
}
