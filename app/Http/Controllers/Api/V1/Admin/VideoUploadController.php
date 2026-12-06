<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BeginVideoUploadRequest;
use App\Http\Requests\Admin\BulkVideoUploadRequest;
use App\Http\Requests\Admin\ImportBunnyVideoRequest;
use App\Http\Resources\EpisodeResource;
use App\Http\Resources\VideoUploadResource;
use App\Jobs\SyncBunnyVideoStatus;
use App\Models\Episode;
use App\Services\Streaming\VideoUploadService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VideoUploadController extends Controller
{
    public function __construct(
        private readonly VideoUploadService $uploads,
    ) {}

    public function begin(BeginVideoUploadRequest $request, Episode $episode): JsonResponse
    {
        $result = $this->uploads->beginUpload(
            $episode,
            $request->validated(),
            $request->user(),
            $request,
        );

        return ApiResponse::data([
            'episode' => new EpisodeResource($result['episode']),
            'upload' => new VideoUploadResource($result['upload']),
            'credentials' => $result['credentials'],
        ], 201);
    }

    public function resign(Request $request, Episode $episode): JsonResponse
    {
        abort_unless(
            $request->user()?->can('bunny.manage') || $request->user()?->can('episodes.manage'),
            403,
        );

        $result = $this->uploads->resignUpload($episode, $request->user(), $request);

        return ApiResponse::data([
            'episode' => new EpisodeResource($result['episode']->loadMissing('series')),
            'upload' => $result['upload'] ? new VideoUploadResource($result['upload']) : null,
            'credentials' => $result['credentials'],
        ]);
    }

    public function import(ImportBunnyVideoRequest $request, Episode $episode): JsonResponse
    {
        $episode = $this->uploads->importExisting(
            $episode,
            $request->string('bunny_video_id')->toString(),
            $request->user(),
            $request,
        );

        return ApiResponse::data(new EpisodeResource($episode));
    }

    public function sync(Request $request, Episode $episode): JsonResponse
    {
        abort_unless(
            $request->user()?->can('bunny.manage') || $request->user()?->can('episodes.manage'),
            403,
        );

        $synced = $this->uploads->syncEpisode($episode);

        return ApiResponse::data(new EpisodeResource($synced->loadMissing('series')));
    }

    public function bulkBegin(BulkVideoUploadRequest $request): JsonResponse
    {
        $episodes = Episode::query()
            ->whereIn('uuid', $request->validated('episode_ids'))
            ->get();

        $results = [];

        foreach ($episodes as $episode) {
            $result = $this->uploads->beginUpload(
                $episode,
                [],
                $request->user(),
                $request,
            );

            $results[] = [
                'episode' => new EpisodeResource($result['episode']),
                'upload' => new VideoUploadResource($result['upload']),
                'credentials' => $result['credentials'],
            ];
        }

        return ApiResponse::data($results, 201);
    }

    public function queueSync(Request $request, Episode $episode): JsonResponse
    {
        abort_unless(
            $request->user()?->can('bunny.manage') || $request->user()?->can('episodes.manage'),
            403,
        );

        SyncBunnyVideoStatus::dispatch($episode->id);

        return ApiResponse::data(['queued' => true, 'episode_id' => $episode->uuid]);
    }
}
