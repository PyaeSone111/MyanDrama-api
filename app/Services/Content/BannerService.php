<?php

namespace App\Services\Content;

use App\Models\Banner;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class BannerService
{
    public function __construct(private readonly AuditLogService $auditLogs) {}

    public function create(array $data, $actor, Request $request): Banner
    {
        $banner = Banner::query()->create([
            ...collect($data)->only([
                'title',
                'image_path',
                'mobile_image_path',
                'series_id',
                'destination_type',
                'destination_url',
                'display_order',
                'starts_at',
                'ends_at',
                'is_active',
            ])->all(),
            'created_by' => $actor->id,
        ]);

        $this->auditLogs->record($actor, 'banner.created', $banner, $data, $request);
        CatalogCache::forgetPublic();

        return $banner->load('series');
    }

    public function update(Banner $banner, array $data, $actor, Request $request): Banner
    {
        $banner->fill(collect($data)->only([
            'title',
            'image_path',
            'mobile_image_path',
            'series_id',
            'destination_type',
            'destination_url',
            'display_order',
            'starts_at',
            'ends_at',
            'is_active',
        ])->all());
        $banner->save();

        $this->auditLogs->record($actor, 'banner.updated', $banner, $data, $request);
        CatalogCache::forgetPublic();

        return $banner->fresh()->load('series');
    }

    public function delete(Banner $banner, $actor, Request $request): void
    {
        $banner->delete();
        $this->auditLogs->record($actor, 'banner.deleted', $banner, [], $request);
        CatalogCache::forgetPublic();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function activeBanners(): array
    {
        return Cache::remember(CatalogCache::BANNERS, CatalogCache::ttl(), function () {
            return \App\Http\Resources\BannerResource::collection(
                $this->queryActiveBanners()
            )->resolve();
        });
    }

    public function queryActiveBanners()
    {
        $now = now();

        return Banner::query()
            ->with('series')
            ->where('is_active', true)
            ->where(function ($q) use ($now) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            })
            ->orderBy('display_order')
            ->get();
    }
}
