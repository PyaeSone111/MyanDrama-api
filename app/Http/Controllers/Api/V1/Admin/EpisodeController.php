<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkEpisodesRequest;
use App\Http\Requests\Admin\StoreEpisodeRequest;
use App\Http\Resources\EpisodeResource;
use App\Jobs\SyncBunnyVideoStatus;
use App\Models\Episode;
use App\Models\Series;
use App\Services\Content\EpisodeService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EpisodeController extends Controller
{
    public function __construct(private readonly EpisodeService $episodes) {}

    public function index(Request $request, Series $series): JsonResponse
    {
        abort_unless($request->user()?->can('episodes.view'), 403);

        $items = $series->episodes()->orderBy('episode_number')->get();

        return ApiResponse::data(EpisodeResource::collection($items));
    }

    public function store(StoreEpisodeRequest $request, Series $series): JsonResponse
    {
        $episode = $this->episodes->create($series, $request->validated(), $request->user(), $request);

        return ApiResponse::data(new EpisodeResource($episode), 201);
    }

    public function bulkStore(BulkEpisodesRequest $request, Series $series): JsonResponse
    {
        $created = $this->episodes->bulkCreate(
            $series,
            $request->validated('episodes'),
            $request->user(),
            $request,
        );

        return ApiResponse::data(EpisodeResource::collection($created), 201);
    }

    public function show(Request $request, Episode $episode): JsonResponse
    {
        abort_unless($request->user()?->can('episodes.view'), 403);

        return ApiResponse::data(new EpisodeResource($episode->load('series')));
    }

    public function update(StoreEpisodeRequest $request, Episode $episode): JsonResponse
    {
        $updated = $this->episodes->update($episode, $request->validated(), $request->user(), $request);

        return ApiResponse::data(new EpisodeResource($updated));
    }

    public function destroy(Request $request, Episode $episode): JsonResponse
    {
        abort_unless($request->user()?->can('episodes.manage'), 403);
        $this->episodes->delete($episode, $request->user(), $request);

        return ApiResponse::data(['deleted' => true]);
    }

    public function publish(Request $request, Episode $episode): JsonResponse
    {
        abort_unless($request->user()?->can('episodes.manage'), 403);

        return ApiResponse::data(new EpisodeResource(
            $this->episodes->publish($episode, $request->user(), $request)
        ));
    }

    public function unpublish(Request $request, Episode $episode): JsonResponse
    {
        abort_unless($request->user()?->can('episodes.manage'), 403);

        return ApiResponse::data(new EpisodeResource(
            $this->episodes->unpublish($episode, $request->user(), $request)
        ));
    }

    public function bulkPublish(BulkEpisodesRequest $request): JsonResponse
    {
        $published = $this->episodes->bulkPublish(
            $request->validated('episode_ids'),
            $request->user(),
            $request,
        );

        return ApiResponse::data(EpisodeResource::collection($published));
    }

    public function syncAll(Request $request, Series $series): JsonResponse
    {
        abort_unless($request->user()?->can('episodes.manage'), 403);

        $queued = 0;

        $series->episodes()
            ->whereNotNull('bunny_video_id')
            ->orderBy('id')
            ->each(function (Episode $episode) use (&$queued) {
                SyncBunnyVideoStatus::dispatch($episode->id);
                $queued++;
            });

        return ApiResponse::data(['queued' => $queued]);
    }

    public function publishAll(Request $request, Series $series): JsonResponse
    {
        abort_unless($request->user()?->can('episodes.manage'), 403);

        return ApiResponse::data(
            $this->episodes->publishAllInSeries($series, $request->user(), $request)
        );
    }

    public function bulkAccess(BulkEpisodesRequest $request): JsonResponse
    {
        $count = $this->episodes->bulkAccess(
            $request->validated('episode_ids'),
            $request->string('access_type')->toString(),
            $request->user(),
            $request,
        );

        return ApiResponse::data(['updated' => $count]);
    }
}
