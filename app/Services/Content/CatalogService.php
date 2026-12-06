<?php

namespace App\Services\Content;

use App\Enums\PublicationStatus;
use App\Http\Resources\BannerResource;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\SeriesResource;
use App\Models\Category;
use App\Models\Episode;
use App\Models\Series;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class CatalogService
{
    public function __construct(
        private readonly BannerService $banners,
        private readonly EpisodeAccessService $access,
        private readonly SeriesService $seriesService,
    ) {}

    /**
     * Cache JSON-safe arrays only — never Eloquent Collections (avoids unserialize incomplete-object errors).
     *
     * @return array<string, mixed>
     */
    public function home(): array
    {
        return Cache::remember(CatalogCache::HOME, CatalogCache::ttl(), function () {
            $published = fn (Builder $q) => $q->where('publication_status', PublicationStatus::Published->value);

            return [
                'banners' => BannerResource::collection($this->banners->queryActiveBanners())->resolve(),
                'featured' => SeriesResource::collection(
                    Series::query()->tap($published)->where('is_featured', true)->latest('published_at')->limit(12)->get()
                )->resolve(),
                'trending' => SeriesResource::collection(
                    Series::query()->tap($published)->orderByDesc('trending_score')->orderByDesc('view_count')->limit(12)->get()
                )->resolve(),
                'latest' => SeriesResource::collection(
                    Series::query()->tap($published)->latest('published_at')->limit(12)->get()
                )->resolve(),
                'popular' => SeriesResource::collection(
                    Series::query()->tap($published)->orderByDesc('view_count')->limit(12)->get()
                )->resolve(),
                'recommended' => SeriesResource::collection(
                    Series::query()->tap($published)->where('is_recommended', true)->latest('published_at')->limit(12)->get()
                )->resolve(),
                'completed' => SeriesResource::collection(
                    Series::query()->tap($published)->where('release_status', 'completed')->latest('published_at')->limit(12)->get()
                )->resolve(),
                'categories' => CategoryResource::collection(
                    Category::query()->where('is_active', true)->orderBy('display_order')->get()
                )->resolve(),
            ];
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function activeCategories(): array
    {
        return Cache::remember(CatalogCache::CATEGORIES, CatalogCache::ttl(), function () {
            return CategoryResource::collection(
                Category::query()->where('is_active', true)->orderBy('display_order')->get()
            )->resolve();
        });
    }

    public function search(Request $request): LengthAwarePaginator
    {
        return $this->seriesService->paginate($request->merge([
            'sort' => $request->input('sort', 'latest'),
        ]), admin: false);
    }

    public function seriesBySlug(string $slug): Series
    {
        return Series::query()
            ->where('slug', $slug)
            ->where('publication_status', PublicationStatus::Published->value)
            ->with(['categories', 'tags'])
            ->withCount([
                'episodes as published_episode_count' => fn ($q) => $q->where('publication_status', PublicationStatus::Published->value),
            ])
            ->firstOrFail();
    }

    public function episodesForSeries(Series $series): array
    {
        $episodes = $series->episodes()
            ->where('publication_status', PublicationStatus::Published->value)
            ->orderBy('episode_number')
            ->get();

        return $episodes->map(function (Episode $episode) use ($series) {
            $episode->setRelation('series', $series);
            $episode->setAttribute('resolved_access', $this->access->resolveAccess($episode, $series));

            return $episode;
        })->all();
    }

    public function related(Series $series, int $limit = 12)
    {
        $categoryIds = $series->categories()->pluck('categories.id');

        return Series::query()
            ->where('publication_status', PublicationStatus::Published->value)
            ->where('id', '!=', $series->id)
            ->when($categoryIds->isNotEmpty(), function ($q) use ($categoryIds) {
                $q->whereHas('categories', fn ($c) => $c->whereIn('categories.id', $categoryIds));
            })
            ->orderByDesc('trending_score')
            ->orderByDesc('view_count')
            ->limit($limit)
            ->get();
    }

    public function publishedEpisode(string $idOrUuid): Episode
    {
        return Episode::query()
            ->with(['series.categories', 'subtitles'])
            ->where(function ($q) use ($idOrUuid) {
                $q->where('uuid', $idOrUuid)->orWhere('id', $idOrUuid);
            })
            ->where('publication_status', PublicationStatus::Published->value)
            ->whereHas('series', fn ($q) => $q->where('publication_status', PublicationStatus::Published->value))
            ->firstOrFail();
    }
}
