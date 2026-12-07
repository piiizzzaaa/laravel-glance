<?php

return [
    'enabled' => env('GLANCE_ENABLED', false),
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
