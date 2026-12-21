<?php

namespace Piiizzzaaa\Glance\PageViews;

use Carbon\CarbonImmutable;
use Piiizzzaaa\Glance\GlanceDatabase;

final class PageViewPerformance
{
    /**
     * @param  list<string>  $routeNames
     * @param  list<array{route: string, path: string, views: int}>  $visibleTargets
     * @return array<string, array<string, array{response_ms: float|null, html_bytes: float|null}>>
     */
    public function between(CarbonImmutable $from, CarbonImmutable $through, array $routeNames, array $visibleTargets): array
    {
        if ($routeNames === [] || ! GlanceDatabase::schema()->hasTable('glance_page_view_performance')) {
            return [];
        }

        $pathsByRoute = [];
        foreach ($visibleTargets as $target) {
            $pathsByRoute[$target['route']][] = $target['path'];
        }
        $report = [];
        foreach (array_chunk($routeNames, 300) as $routes) {
            $paths = array_merge([''], ...array_values(array_intersect_key($pathsByRoute, array_fill_keys($routes, true))));
            foreach (array_chunk(array_unique($paths), 500) as $pathChunk) {
                $rows = GlanceDatabase::connection()->table('glance_page_view_performance')
                    ->whereBetween('day', [$from->toDateString(), $through->toDateString()])
                    ->whereIn('route', $routes)
                    ->whereIn('path', $pathChunk)
                    ->selectRaw('route, path, SUM(response_us) AS response_us, SUM(timed) AS timed, SUM(html_bytes) AS html_bytes, SUM(sized) AS sized')
                    ->groupBy('route', 'path')
                    ->get();

                foreach ($rows as $row) {
                    $report[$row->route][$row->path] = [
                        'response_ms' => $row->timed > 0 ? $row->response_us / $row->timed / 1000 : null,
                        'html_bytes' => $row->sized > 0 ? $row->html_bytes / $row->sized : null,
                    ];
                }
            }
        }

        return $report;
    }
}
