<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSeriesRequest;
use App\Http\Requests\Admin\UpdateSeriesRequest;
use App\Http\Requests\Admin\UploadSeriesCoverRequest;
use App\Http\Resources\SeriesResource;
use App\Models\Series;
use App\Services\Content\SeriesService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SeriesController extends Controller
{
    public function __construct(private readonly SeriesService $series) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('series.view'), 403);

        $paginator = $this->series->paginate($request, admin: true);

        return ApiResponse::data(
            SeriesResource::collection($paginator->items()),
            200,
            [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        );
    }

    public function store(StoreSeriesRequest $request): JsonResponse
    {
        $created = $this->series->create($request->validated(), $request->user(), $request);

        return ApiResponse::data(new SeriesResource($created), 201);
    }

    public function show(Request $request, Series $series): JsonResponse
    {
        abort_unless($request->user()?->can('series.view'), 403);

        $series->load(['categories', 'tags'])->loadCount([
            'episodes as published_episode_count' => fn ($q) => $q->where('publication_status', 'published'),
        ]);

        return ApiResponse::data(new SeriesResource($series));
    }

    public function update(UpdateSeriesRequest $request, Series $series): JsonResponse
    {
        $updated = $this->series->update($series, $request->validated(), $request->user(), $request);

        return ApiResponse::data(new SeriesResource($updated));
    }

    public function destroy(Request $request, Series $series): JsonResponse
    {
        abort_unless($request->user()?->can('series.manage'), 403);
        $this->series->delete($series, $request->user(), $request);

        return ApiResponse::data(['deleted' => true]);
    }

    public function restore(Request $request, string $uuid): JsonResponse
    {
        abort_unless($request->user()?->can('series.manage'), 403);
        $series = Series::withTrashed()->where('uuid', $uuid)->firstOrFail();
        $restored = $this->series->restore($series, $request->user(), $request);

        return ApiResponse::data(new SeriesResource($restored));
    }

    public function publish(Request $request, Series $series): JsonResponse
    {
        abort_unless($request->user()?->can('series.manage'), 403);

        return ApiResponse::data(new SeriesResource(
            $this->series->publish($series, $request->user(), $request)
        ));
    }

    public function unpublish(Request $request, Series $series): JsonResponse
    {
        abort_unless($request->user()?->can('series.manage'), 403);

        return ApiResponse::data(new SeriesResource(
            $this->series->unpublish($series, $request->user(), $request)
        ));
    }

    public function uploadCover(UploadSeriesCoverRequest $request, Series $series): JsonResponse
    {
        return ApiResponse::data(new SeriesResource(
            $this->series->uploadCover(
                $series,
                $request->file('cover'),
                $request->user(),
                $request,
            )
        ));
    }

    public function removeCover(Request $request, Series $series): JsonResponse
    {
        abort_unless($request->user()?->can('series.manage'), 403);

        return ApiResponse::data(new SeriesResource(
            $this->series->removeCover($series, $request->user(), $request)
        ));
    }
}
