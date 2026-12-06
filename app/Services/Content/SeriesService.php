<?php

namespace App\Services\Content;

use App\Enums\PublicationStatus;
use App\Jobs\DeleteBunnyVideosJob;
use App\Models\Episode;
use App\Models\Series;
use App\Models\Tag;
use App\Services\AuditLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SeriesService
{
    public function __construct(
        private readonly AuditLogService $auditLogs,
    ) {}

    public function paginate(Request $request, bool $admin = false): LengthAwarePaginator
    {
        return Series::query()
            ->with(['categories', 'tags'])
            ->withCount([
                'episodes as published_episode_count' => fn ($q) => $q->where('publication_status', PublicationStatus::Published->value),
            ])
            ->when(! $admin, fn ($q) => $q->where('publication_status', PublicationStatus::Published->value))
            ->when($request->filled('status'), fn ($q) => $q->where('publication_status', $request->string('status')->toString()))
            ->when($request->filled('release_status'), fn ($q) => $q->where('release_status', $request->string('release_status')->toString()))
            ->when($request->filled('category'), function ($q) use ($request) {
                $q->whereHas('categories', fn ($c) => $c->where('slug', $request->string('category')->toString()));
            })
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = $request->string('search')->toString();
                $q->where(function ($inner) use ($search) {
                    $inner->where('title', 'like', "%{$search}%")
                        ->orWhere('title_my', 'like', "%{$search}%")
                        ->orWhere('original_title', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%");
                });
            })
            ->when($request->boolean('featured'), fn ($q) => $q->where('is_featured', true))
            ->when($request->boolean('recommended'), fn ($q) => $q->where('is_recommended', true))
            ->when($request->boolean('completed'), fn ($q) => $q->where('release_status', 'completed'))
            ->when($request->string('sort')->toString() === 'popular', fn ($q) => $q->orderByDesc('view_count'))
            ->when($request->string('sort')->toString() === 'trending', fn ($q) => $q->orderByDesc('trending_score')->orderByDesc('view_count'))
            ->when($request->string('sort')->toString() === 'latest' || ! $request->filled('sort'), fn ($q) => $q->latest('published_at')->latest('id'))
            ->paginate((int) $request->integer('per_page', 20));
    }

    public function create(array $data, $actor, Request $request): Series
    {
        return DB::transaction(function () use ($data, $actor, $request) {
            $series = Series::query()->create([
                ...$this->payload($data),
                'slug' => $this->uniqueSlug($data['slug'] ?? $data['title']),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
                'publication_status' => $data['publication_status'] ?? PublicationStatus::Draft->value,
            ]);

            $this->syncRelations($series, $data);
            $this->auditLogs->record($actor, 'series.created', $series, [
                'title' => $series->title,
            ], $request);
            CatalogCache::forgetPublic();

            return $series->load(['categories', 'tags'])->loadCount([
                'episodes as published_episode_count' => fn ($q) => $q->where('publication_status', PublicationStatus::Published->value),
            ]);
        });
    }

    public function update(Series $series, array $data, $actor, Request $request): Series
    {
        return DB::transaction(function () use ($series, $data, $actor, $request) {
            if (isset($data['slug']) || isset($data['title'])) {
                $data['slug'] = $this->uniqueSlug($data['slug'] ?? $data['title'] ?? $series->title, $series->id);
            }

            $series->fill([
                ...$this->payload($data),
                'updated_by' => $actor->id,
            ]);
            $series->save();

            $this->syncRelations($series, $data);
            $this->auditLogs->record($actor, 'series.updated', $series, [
                'fields' => array_keys($data),
            ], $request);
            CatalogCache::forgetPublic();

            return $series->fresh()->load(['categories', 'tags'])->loadCount([
                'episodes as published_episode_count' => fn ($q) => $q->where('publication_status', PublicationStatus::Published->value),
            ]);
        });
    }

    public function publish(Series $series, $actor, Request $request): Series
    {
        $series->forceFill([
            'publication_status' => PublicationStatus::Published,
            'published_at' => $series->published_at ?? now(),
            'updated_by' => $actor->id,
        ])->save();

        $this->auditLogs->record($actor, 'series.published', $series, [], $request);
        CatalogCache::forgetPublic();

        return $series->fresh()->load(['categories', 'tags']);
    }

    public function unpublish(Series $series, $actor, Request $request): Series
    {
        $series->forceFill([
            'publication_status' => PublicationStatus::Unpublished,
            'updated_by' => $actor->id,
        ])->save();

        $this->auditLogs->record($actor, 'series.unpublished', $series, [], $request);
        CatalogCache::forgetPublic();

        return $series->fresh()->load(['categories', 'tags']);
    }

    public function delete(Series $series, $actor, Request $request): void
    {
        $bunnyVideoIds = DB::transaction(function () use ($series, $actor, $request) {
            $videoIds = Episode::query()
                ->where('series_id', $series->id)
                ->whereNotNull('bunny_video_id')
                ->pluck('bunny_video_id')
                ->filter()
                ->unique()
                ->values()
                ->all();

            Episode::query()
                ->where('series_id', $series->id)
                ->whereNotNull('bunny_video_id')
                ->update([
                    'bunny_video_id' => null,
                    'bunny_library_id' => null,
                    'updated_by' => $actor->id,
                ]);

            Episode::query()->where('series_id', $series->id)->delete();
            $series->delete();

            $this->auditLogs->record($actor, 'series.deleted', $series, [
                'bunny_videos_queued' => count($videoIds),
            ], $request);

            return $videoIds;
        });

        if ($bunnyVideoIds !== []) {
            DeleteBunnyVideosJob::dispatch($bunnyVideoIds);
        }

        CatalogCache::forgetPublic();
    }

    public function restore(Series $series, $actor, Request $request): Series
    {
        $series->restore();
        $this->auditLogs->record($actor, 'series.restored', $series, [], $request);
        CatalogCache::forgetPublic();

        return $series->fresh()->load(['categories', 'tags']);
    }

    public function uploadCover(Series $series, UploadedFile $file, $actor, Request $request): Series
    {
        $path = $file->store('series/covers', 'public');

        if ($series->cover_image_path && Storage::disk('public')->exists($series->cover_image_path)) {
            Storage::disk('public')->delete($series->cover_image_path);
        }

        $series->forceFill([
            'cover_image_path' => $path,
            'updated_by' => $actor->id,
        ])->save();

        $this->auditLogs->record($actor, 'series.cover_uploaded', $series, [
            'cover_image_path' => $path,
        ], $request);
        CatalogCache::forgetPublic();

        return $series->fresh()->load(['categories', 'tags'])->loadCount([
            'episodes as published_episode_count' => fn ($q) => $q->where('publication_status', PublicationStatus::Published->value),
        ]);
    }

    public function removeCover(Series $series, $actor, Request $request): Series
    {
        if ($series->cover_image_path && Storage::disk('public')->exists($series->cover_image_path)) {
            Storage::disk('public')->delete($series->cover_image_path);
        }

        $series->forceFill([
            'cover_image_path' => null,
            'updated_by' => $actor->id,
        ])->save();

        $this->auditLogs->record($actor, 'series.cover_removed', $series, [], $request);
        CatalogCache::forgetPublic();

        return $series->fresh()->load(['categories', 'tags']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payload(array $data): array
    {
        return collect($data)->only([
            'title',
            'title_my',
            'original_title',
            'slug',
            'short_description',
            'description',
            'cover_image_path',
            'landscape_banner_path',
            'trailer_video_id',
            'original_language',
            'subtitle_languages',
            'country',
            'release_year',
            'cast',
            'director',
            'expected_total_episodes',
            'free_episode_count',
            'publication_status',
            'release_status',
            'is_featured',
            'is_recommended',
            'trending_override',
            'display_order',
        ])->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncRelations(Series $series, array $data): void
    {
        if (array_key_exists('category_ids', $data)) {
            $series->categories()->sync($data['category_ids'] ?? []);
        }

        if (array_key_exists('tag_ids', $data) || array_key_exists('tags', $data)) {
            $tagIds = $data['tag_ids'] ?? [];

            if (! empty($data['tags']) && is_array($data['tags'])) {
                foreach ($data['tags'] as $tagName) {
                    $tag = Tag::query()->firstOrCreate(
                        ['slug' => Str::slug($tagName)],
                        ['name' => $tagName],
                    );
                    $tagIds[] = $tag->id;
                }
            }

            $series->tags()->sync(array_values(array_unique($tagIds)));
        }
    }

    private function uniqueSlug(string $value, ?int $ignoreId = null): string
    {
        $base = Str::slug($value) ?: Str::random(8);
        $slug = $base;
        $i = 1;

        while (
            Series::withTrashed()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }
}
