<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\EpisodeResource;
use App\Http\Resources\SeriesResource;
use App\Services\Content\BannerService;
use App\Services\Content\CatalogService;
use App\Services\Content\EpisodeAccessService;
use App\Services\Content\SeriesService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function __construct(
        private readonly CatalogService $catalog,
        private readonly SeriesService $seriesService,
        private readonly EpisodeAccessService $access,
    ) {}

    public function home(): JsonResponse
    {
        return ApiResponse::data($this->catalog->home());
    }

    public function banners(): JsonResponse
    {
        return ApiResponse::data(app(BannerService::class)->activeBanners());
    }

    public function categories(): JsonResponse
    {
        return ApiResponse::data($this->catalog->activeCategories());
    }

    public function series(Request $request): JsonResponse
    {
        $paginator = $this->seriesService->paginate($request, admin: false);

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

    public function trending(Request $request): JsonResponse
    {
        return $this->series($request->merge(['sort' => 'trending']));
    }

    public function latest(Request $request): JsonResponse
    {
        return $this->series($request->merge(['sort' => 'latest']));
    }

    public function popular(Request $request): JsonResponse
    {
        return $this->series($request->merge(['sort' => 'popular']));
    }

    public function show(string $slug): JsonResponse
    {
        $series = $this->catalog->seriesBySlug($slug);

        return ApiResponse::data(new SeriesResource($series));
    }

    public function episodes(string $slug): JsonResponse
    {
        $series = $this->catalog->seriesBySlug($slug);
        $episodes = $this->catalog->episodesForSeries($series);

        return ApiResponse::data(EpisodeResource::collection($episodes)->resolve());
    }

    public function related(string $slug): JsonResponse
    {
        $series = $this->catalog->seriesBySlug($slug);

        return ApiResponse::data(SeriesResource::collection($this->catalog->related($series))->resolve());
    }

    public function episode(string $id): JsonResponse
    {
        $episode = $this->catalog->publishedEpisode($id);
        $episode->setAttribute('resolved_access', $this->access->resolveAccess($episode));

        return ApiResponse::data((new EpisodeResource($episode))->resolve());
    }

    public function search(Request $request): JsonResponse
    {
        $paginator = $this->catalog->search($request);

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
}
