<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\WatchHistoryResource;
use App\Models\Episode;
use App\Services\Engagement\WatchHistoryService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WatchProgressController extends Controller
{
    public function __construct(
        private readonly WatchHistoryService $history,
    ) {}

    public function show(Request $request, Episode $episode): JsonResponse
    {
        $progress = $this->history->getProgress($request->user(), $episode);

        return ApiResponse::data($progress ? new WatchHistoryResource($progress) : null);
    }

    public function update(Request $request, Episode $episode): JsonResponse
    {
        $episode->loadMissing('series');

        $data = $request->validate([
            'position_seconds' => ['required', 'integer', 'min:0'],
            'duration_seconds' => ['nullable', 'integer', 'min:0'],
            'progress_version' => ['nullable', 'integer', 'min:0'],
        ]);

        return ApiResponse::data(new WatchHistoryResource(
            $this->history->upsertProgress($request->user(), $episode, $data)
        ));
    }
}
