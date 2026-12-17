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
    public const PIE_DIMENSIONS = ['browser', 'os', 'device', 'language', 'locale'];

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
        $routes = $this->routesInGroup($views, $filters->from, $filters->through, $filters->group, $groups);

        $customDefinition = $dimensions->definitions()[$dimension] ?? null;
        $custom = $customDefinition !== null;
        $value = $request->query('value');
        $selected = is_string($value) && $value !== '' && strlen($value) <= 253 ? $value : null;
        $showPie = $custom || in_array($dimension, self::PIE_DIMENSIONS, true);
        $selectedValues = [];
        if ($custom) {
            $values = is_string($value) ? json_decode($value, true, depth: 2) : null;
            $selectedValues = array_values(array_unique(array_filter(
                is_array($values) && array_is_list($values) ? $values : ($selected === null ? [] : [$selected]),
                static fn ($value): bool => is_string($value) && $value !== '' && strlen($value) <= 100,
            )));
            $selected = $selectedValues === [] ? null : json_encode($selectedValues, JSON_INVALID_UTF8_SUBSTITUTE);
        } elseif ($showPie && $selected !== null) {
            $selectedValues = array_values(array_unique(array_filter(
                explode(',', $selected),
                static fn (string $value): bool => $value !== '',
            )));
            $selected = $selectedValues === [] ? null : implode(',', $selectedValues);
        }
        $valueFilter = $selectedValues ?: $selected;
        $report = $totals->trafficReport($filters->from, $filters->through, $dimension, $routes, $valueFilter);
        $comparison = $report === null ? null : $filters->coveredComparison($totals->firstRecordedDay($dimension, byRoute: $routes !== null));
        $previous = null;
        if ($comparison !== null) {
            [$comparisonFrom, $comparisonTo] = $comparison;
            $comparisonRoutes = $this->routesInGroup($views, $comparisonFrom, $comparisonTo, $filters->group, $groups);
            $topRouteNames = array_map(strval(...), array_keys($report['topRoutes'] ?? []));
            $compareTopRoutes = $comparisonRoutes !== null || ($topRouteNames !== []
                && $filters->coveredComparison($totals->firstRecordedDay($dimension, byRoute: true)) !== null);
            $previous = $totals->trafficComparison(
                $comparisonFrom, $comparisonTo, $dimension, $comparisonRoutes, $valueFilter, $topRouteNames, $compareTopRoutes,
            );
        }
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
                'previous' => ($previous['routes'] ?? null) === null ? null : ($previous['routes'][$name] ?? 0),
                'url' => route('glance.routes', $filters->query() + ['q' => $name], absolute: false),
            ];
        }

        return view('glance::traffic', [
            'locale' => $locale,
            'filters' => $filters,
            'dimension' => $dimension,
            'dimensionLabels' => $labels,
            'customDimension' => $customDefinition,
            'reportRoute' => $custom ? 'glance.traffic.dimension' : 'glance.traffic.'.$dimension,
            'reportParameters' => $custom ? ['dimension' => $dimension] : [],
            'selected' => $selected,
            'selectedValues' => $selectedValues,
            'showPie' => $showPie,
            'groupLabels' => $routeGroups->labels($groups),
            'liveEnabled' => CounterBuffer::liveEnabled(),
            'dataUpdatedAt' => $counters->latestProcessedAt(),
            'report' => $report,
            'previousTraffic' => $previous,
            'unit' => $unit,
            'series' => $days === [] ? [] : DashboardPeriodChart::bars($from, $filters->through, $unit, $days, $locale),
            'topRoutes' => $topRoutes,
            'doiReferrers' => $dimension === 'source' && $selected === 'doi' && $report !== null
                ? $totals->doiReferrers($filters->from, $filters->through, $routes) : null,
        ]);
    }

    /** @param array<string, list<string>> $groups
     *  @return list<string>|null
     */
    private function routesInGroup(PageViewStore $views, CarbonImmutable $from, CarbonImmutable $through, ?string $group, array $groups): ?array
    {
        if ($group === null) {
            return null;
        }

        $routes = array_map(strval(...), array_keys($views->totalsByRoute($from, $through) ?? []));

        return array_values(array_filter($routes, fn (string $route): bool => RouteGroups::matchGroup($route, $groups) === $group));
    }
}
