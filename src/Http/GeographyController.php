<?php

namespace Piiizzzaaa\Glance\Http;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\PageViews\DimensionTotals;
use Piiizzzaaa\Glance\PageViews\Geography;
use Piiizzzaaa\Glance\PageViews\PageViewDimensions;
use Piiizzzaaa\Glance\PageViews\PageViewStore;
use Piiizzzaaa\Glance\PageViews\RouteGroups;

final class GeographyController
{
    public function __invoke(
        Request $request,
        DashboardLocale $locale,
        RouteGroups $routeGroups,
        PageViewDimensions $dimensions,
        PageViewStore $views,
        DimensionTotals $totals,
        CounterStore $counters,
    ): View {
        abort_unless(config('glance.preview_enabled') && Geography::enabled(), 404);
        $locale->useRequest($request);

        $groups = $routeGroups->patterns();
        $filters = DashboardFilters::fromRequest($request, $groups, withGeography: true);
        $codes = Geography::codes($filters->geography);
        $routesFor = static function (CarbonImmutable $from, CarbonImmutable $to) use ($filters, $views, $groups): ?array {
            if ($filters->group === null) {
                return null;
            }

            return array_values(array_filter(
                array_keys($views->totalsByRoute($from, $to) ?? []),
                static fn ($route): bool => RouteGroups::matchGroup((string) $route, $groups) === $filters->group,
            ));
        };
        $routes = $routesFor($filters->from, $filters->through);
        $report = $totals->trafficReport(
            $filters->from, $filters->through, Geography::DIMENSION, $routes, $codes, includeTopRoutes: false,
        );
        $ranked = $report['ranked'] ?? [];
        $selectedCounts = $codes === null ? $ranked : array_intersect_key($ranked, array_flip($codes));
        $comparison = $filters->coveredComparison($totals->firstRecordedDay(Geography::DIMENSION, byRoute: $routes !== null));
        $previous = $comparison === null ? null : $totals->trafficComparison(
            $comparison[0], $comparison[1], Geography::DIMENSION, $routesFor(...$comparison), $codes, [], false,
        );
        $unit = DashboardPeriodChart::unit($filters, hourly: false);
        $days = $report['days'] ?? [];
        $query = $filters->query();
        $ranking = [];
        foreach ($selectedCounts as $code => $count) {
            $ranking[] = [
                'label' => $locale->geography((string) $code),
                'value' => $count,
                'previous' => $previous === null ? null : ($previous['values'][$code] ?? 0),
                'url' => route('glance.geography', ['geo' => $code] + $query, absolute: false),
            ];
        }

        return view('glance::geography', [
            'locale' => $locale,
            'filters' => $filters,
            'groupLabels' => $routeGroups->labels($groups),
            'dimensionLabels' => $dimensions->dashboardLabels(),
            'liveEnabled' => CounterBuffer::liveEnabled(),
            'dataUpdatedAt' => $counters->latestProcessedAt(),
            'ranked' => $selectedCounts,
            'ranking' => $ranking,
            'total' => $report === null ? null : array_sum($selectedCounts),
            'previousTotal' => $previous['selected'] ?? null,
            'knownCountries' => count(array_diff_key($selectedCounts, ['unknown' => true])),
            'series' => $days === [] ? [] : DashboardPeriodChart::bars(
                $filters->from->diffInDays($filters->through) > 366
                    ? CarbonImmutable::parse(array_key_first($days), $filters->from->timezone) : $filters->from,
                $filters->through, $unit, $days, $locale,
            ),
        ]);
    }
}
