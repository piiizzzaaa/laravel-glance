<?php

namespace Piiizzzaaa\Glance\PageViews;

use Filament\FilamentServiceProvider;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Pulse\PulseServiceProvider;

final class RouteGroups
{
    /**
     * @param  array<string, list<string>>  $groups
     */
    public static function matchGroup(string $route, array $groups): ?string
    {
        foreach ($groups as $group => $patterns) {
            if (Str::is($patterns, $route)) {
                return (string) $group;
            }
        }

        return null;
    }

    /**
     * @return array<string, list<string>>
     */
    public function patterns(): array
    {
        $custom = config('glance.route_groups', []);
        $integrations = config('glance.package_groups', []);
        $builtIn = ['api' => ['api', 'api.*']];

        foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
            $path = trim($route->uri(), '/');

            if ($path === 'api' || str_starts_with($path, 'api/')) {
                $builtIn['api'][] = (string) $name;
            }
        }

        if (($integrations['pulse'] ?? true) && app()->providerIsLoaded(PulseServiceProvider::class) && Route::has('pulse')) {
            $builtIn['pulse'] = ['pulse'];
        }

        if (($integrations['filament'] ?? true) && app()->providerIsLoaded(FilamentServiceProvider::class)) {
            foreach (array_keys(Route::getRoutes()->getRoutesByName()) as $name) {
                if (Str::startsWith($name, 'filament.')) {
                    $builtIn['filament'] = ['filament.*'];

                    break;
                }
            }
        }

        return $custom + $builtIn;
    }

    /**
     * @param  array<string, list<string>>  $patterns
     * @return array<string, string>
     */
    public function labels(array $patterns): array
    {
        $overrides = config('glance.route_group_labels', []);
        $labels = [];

        foreach (array_keys($patterns) as $group) {
            $labels[$group] = $overrides[$group] ?? match ($group) {
                'api', 'pulse', 'filament' => 'glance::dashboard.'.$group,
                default => (string) $group,
            };
        }

        return $labels;
    }
}
