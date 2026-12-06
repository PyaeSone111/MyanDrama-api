<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveEpisodeSubtitleContentRequest;
use App\Http\Requests\Admin\StoreEpisodeSubtitleRequest;
use App\Http\Requests\Admin\UpdateEpisodeSubtitleRequest;
use App\Http\Requests\Admin\UploadEpisodeSubtitleRequest;
use App\Http\Resources\EpisodeSubtitleResource;
use App\Models\Episode;
use App\Models\EpisodeSubtitle;
use App\Services\Streaming\EpisodeSubtitleService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EpisodeSubtitleController extends Controller
{
    public function __construct(
        private readonly EpisodeSubtitleService $subtitles,
    ) {}

    public function index(Request $request, Episode $episode): JsonResponse
    {
        abort_unless($request->user()?->can('episodes.view'), 403);

        return ApiResponse::data(
            EpisodeSubtitleResource::collection($this->subtitles->list($episode))
        );
    }

    public function store(StoreEpisodeSubtitleRequest $request, Episode $episode): JsonResponse
    {
        $subtitle = $this->subtitles->create(
            $episode,
            $request->validated(),
            $request->user(),
            $request,
        );

        return ApiResponse::data(new EpisodeSubtitleResource($subtitle), 201);
    }

    public function upload(UploadEpisodeSubtitleRequest $request, Episode $episode): JsonResponse
    {
        $subtitle = $this->subtitles->upload(
            $episode,
            $request->file('file'),
            $request->validated(),
            $request->user(),
            $request,
        );

        return ApiResponse::data(new EpisodeSubtitleResource($subtitle));
    }

    public function content(Request $request, EpisodeSubtitle $subtitle): JsonResponse
    {
        abort_unless($request->user()?->can('episodes.view'), 403);

        return ApiResponse::data([
            'content' => $this->subtitles->getContent($subtitle),
        ]);
    }

    public function saveContent(
        SaveEpisodeSubtitleContentRequest $request,
        EpisodeSubtitle $subtitle,
    ): JsonResponse {
        $updated = $this->subtitles->saveContent(
            $subtitle,
            (string) $request->validated('content'),
            $request->user(),
            $request,
        );

        return ApiResponse::data(new EpisodeSubtitleResource($updated));
    }

    public function update(
        UpdateEpisodeSubtitleRequest $request,
        EpisodeSubtitle $subtitle,
    ): JsonResponse {
        $updated = $this->subtitles->update(
            $subtitle,
            $request->validated(),
            $request->user(),
            $request,
        );

        return ApiResponse::data(new EpisodeSubtitleResource($updated));
    }

    public function destroy(Request $request, EpisodeSubtitle $subtitle): JsonResponse
    {
        abort_unless($request->user()?->can('episodes.manage'), 403);

        $this->subtitles->delete($subtitle, $request->user(), $request);

        return ApiResponse::data(['deleted' => true]);
    }

    public function sync(Request $request, Episode $episode): JsonResponse
    {
        abort_unless($request->user()?->can('episodes.manage'), 403);

        $synced = $this->subtitles->syncFromProvider($episode, $request->user(), $request);

        return ApiResponse::data(EpisodeSubtitleResource::collection($synced));
    }

    public function languages(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()?->can('episodes.view') || $request->user()?->can('episodes.manage'),
            403,
        );

        $all = config('subtitles.languages', []);
        $primary = config('subtitles.primary', ['en', 'my']);

        return ApiResponse::data([
            'primary' => collect($primary)
                ->map(fn ($code) => [
                    'code' => $code,
                    'label' => $all[$code] ?? $code,
                ])
                ->values()
                ->all(),
            'all' => collect($all)
                ->map(fn ($label, $code) => [
                    'code' => $code,
                    'label' => $label,
                ])
                ->values()
                ->all(),
        ]);
    }
}
