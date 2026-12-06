<?php

return [
    'catalog_cache_ttl' => (int) env('CATALOG_CACHE_TTL', 60),

    'analytics' => [
        'qualified_view_seconds' => (int) env('ANALYTICS_QUALIFIED_VIEW_SECONDS', 10),
        'retention_days' => (int) env('ANALYTICS_RETENTION_DAYS', 90),
        'trending_window_days' => (int) env('ANALYTICS_TRENDING_WINDOW_DAYS', 7),
    ],
];
