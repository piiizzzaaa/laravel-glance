<?php

namespace Piiizzzaaa\Glance\PageViews;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Piiizzzaaa\Glance\GlanceDatabase;

final class PageViewTargets
{
    public const REPORT_LIMIT = 25;

    public function path(Request $request, Route $route): ?string
    {
        $allowed = config('glance.page_view_target_parameters', [])[$route->getName()] ?? [];

        if ($allowed === [] || ! preg_match_all('/\{([^}]+)\}/', $route->uri(), $matches)) {
            return null;
        }

        foreach ($matches[1] as $placeholder) {
            $parameter = rtrim($placeholder, '?');
            $value = $route->originalParameter($parameter);

            if ($value !== null && (! in_array($parameter, $allowed, true)
                || ! is_string($value)
                || ! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._~-]{0,127}$/D', $value))) {
                return null;
            }
        }

        $path = $request->getPathInfo();

        return strlen($path) <= 400 ? $path : null;
    }

    /**
     * @param  array<string>|null  $routeNames
     * @return list<array{route: string, path: string, views: int}>
     */
    public function between(CarbonImmutable $from, CarbonImmutable $through, string $search = '', ?array $routeNames = null): array
    {
        if ($routeNames === [] || ! GlanceDatabase::schema()->hasTable('glance_page_view_targets')) {
            return [];
        }

        return $this->totals($from, $through, $search, $routeNames)
            ->orderByDesc('total')
            ->orderBy('path')
            ->orderBy('route')
            ->limit(self::REPORT_LIMIT)
            ->get()
            ->map(static fn (object $row): array => ['route' => $row->route, 'path' => $row->path, 'views' => (int) $row->total])
            ->all();
    }

    /**
     * @param  array<string>  $routeNames
     * @param  array<string>  $matchingRoutes  Templates that match the search directly
     * @return array<string, array{paths: list<array{route: string, path: string, views: int}>, hasMore: bool}>
     */
    public function forTree(CarbonImmutable $from, CarbonImmutable $through, string $search, array $routeNames, array $matchingRoutes): array
    {
        if ($routeNames === [] || ! GlanceDatabase::schema()->hasTable('glance_page_view_targets')) {
            return [];
        }

        $totals = $this->totals($from, $through, $search, $routeNames, $matchingRoutes);

        return GlanceDatabase::connection()->query()->fromSub($totals, 'target_totals')
            ->orderByDesc('total')
            ->orderBy('path')
            ->groupLimit(self::REPORT_LIMIT + 1, 'route')
            ->get()
            ->groupBy('route')
            ->map(static fn ($rows): array => [
                'paths' => $rows->take(self::REPORT_LIMIT)
                    ->map(static fn (object $row): array => ['route' => $row->route, 'path' => $row->path, 'views' => (int) $row->total])
                    ->all(),
                'hasMore' => $rows->count() > self::REPORT_LIMIT,
            ])
            ->all();
    }

    private function totals(CarbonImmutable $from, CarbonImmutable $through, string $search, ?array $routeNames, array $matchingRoutes = []): Builder
    {
        $query = GlanceDatabase::connection()->table('glance_page_view_targets')
            ->whereBetween('day', [$from->toDateString(), $through->toDateString()]);

        if ($routeNames !== null) {
            $query->whereIn('route', $routeNames);
        }

        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $query) use ($pattern, $matchingRoutes): void {
                $query->whereRaw("LOWER(path) LIKE LOWER(?) ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(route) LIKE LOWER(?) ESCAPE '!'", [$pattern]);

                if ($matchingRoutes !== []) {
                    $query->orWhereIn('route', $matchingRoutes);
                }
            });
        }

        return $query->selectRaw('route, path, SUM(views) AS total')
            ->groupBy('route', 'path');
    }
}
