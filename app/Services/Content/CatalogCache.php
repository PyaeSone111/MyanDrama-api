<?php

namespace App\Services\Content;

use Illuminate\Support\Facades\Cache;

class CatalogCache
{
    public const HOME = 'catalog:home';

    public const CATEGORIES = 'catalog:categories';

    public const BANNERS = 'catalog:banners';

    public const POPULAR = 'catalog:popular';

    public const TRENDING = 'catalog:trending';

    public static function ttl(): int
    {
        return (int) config('myandrama.catalog_cache_ttl', 60);
    }

    public static function forgetPublic(): void
    {
        Cache::forget(self::HOME);
        Cache::forget(self::CATEGORIES);
        Cache::forget(self::BANNERS);
        Cache::forget(self::POPULAR);
        Cache::forget(self::TRENDING);
    }
}
