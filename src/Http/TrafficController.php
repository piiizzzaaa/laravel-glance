<?php

namespace Piiizzzaaa\Glance\Http;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\PageViews\DimensionTotals;
use Piiizzzaaa\Glance\PageViews\PageViewDimensions;
use Piiizzzaaa\Glance\PageViews\PageViewStore;
use Piiizzzaaa\Glance\PageViews\RouteGroups;

final class TrafficController
{
    public function __invoke(
        Request $request,
        DashboardLocale $locale,
        RouteGroups $routeGroups,
        PageViewDimensions $dimensions,
        DimensionTotals $totals,
        PageViewStore $views,
        CounterStore $counters,
        Router $router,
        string $dimension,
    ): View {
        $labels = $dimensions->dashboardLabels();
        abort_unless(config('glance.preview_enabled') && isset($labels[$dimension]), 404);
        $locale->useRequest($request);

        $groups = $routeGroups->patterns();
        $filters = DashboardFilters::fromRequest($request, $groups);
        $routes = null;
        if ($filters->group !== null) {
            $routeTotals = $views->totalsByRoute($filters->from, $filters->through) ?? [];
            $routes = array_values(array_filter(array_map(strval(...), array_keys($routeTotals)),
                fn (string $route): bool => RouteGroups::matchGroup($route, $groups) === $filters->group));
        }

        $value = $request->query('value');
        $selected = is_string($value) && $value !== '' && strlen($value) <= 253 ? $value : null;
        $report = $totals->trafficReport($filters->from, $filters->through, $dimension, $routes, $selected);
        $unit = DashboardPeriodChart::unit($filters, hourly: false);
        $days = $report['days'] ?? [];
        $from = $filters->from;
        if ($days !== [] && $from->diffInDays($filters->through) > 366) {
            $from = CarbonImmutable::parse(array_key_first($days), $from->timezone);
        }
        $topRoutes = [];
        foreach ($report['topRoutes'] ?? [] as $name => $count) {
            $route = $router->getRoutes()->getByName((string) $name);
            $topRoutes[] = [
                'label' => $route === null ? (string) $name : '/'.ltrim($route->uri(), '/'),
                'detail' => (string) $name,
                'value' => $count,
                'url' => route('glance.routes', $filters->query() + ['q' => $name], absolute: false),
            ];
        }

        return view('glance::traffic', [
            'locale' => $locale,
            'filters' => $filters,
            'dimension' => $dimension,
            'dimensionLabels' => $labels,
            'selected' => $selected,
            'groupLabels' => $routeGroups->labels($groups),
            'liveEnabled' => CounterBuffer::liveEnabled(),
            'dataUpdatedAt' => $counters->latestProcessedAt(),
            'report' => $report,
            'unit' => $unit,
            'series' => $days === [] ? [] : DashboardPeriodChart::bars($from, $filters->through, $unit, $days, $locale),
            'topRoutes' => $topRoutes,
        ]);
    }
}
