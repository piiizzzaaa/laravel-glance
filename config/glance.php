<?php

return [
    'enabled' => env('GLANCE_ENABLED', false),
    'page_view_mode' => env('GLANCE_PAGE_VIEW_MODE', 'automatic'),
    'page_view_include_routes' => [],
    'page_view_include_paths' => [],
    'page_view_include_groups' => [],
    'page_view_exclude_routes' => [],
    'page_view_exclude_paths' => [],
    'page_view_exclude_groups' => [],
    'path' => env('GLANCE_PATH', 'glance'),
    'preview_enabled' => env('GLANCE_PREVIEW_ENABLED', false),
    'redis_connection' => env('GLANCE_REDIS_CONNECTION', 'default'),
    'redis_prefix' => env('GLANCE_REDIS_PREFIX', 'glance'),
    'route_groups' => [],
    'route_group_labels' => [],
    'package_groups' => [
        'pulse' => true,
        'filament' => true,
    ],
    'events' => [],
    'event_measurements' => [],
];
