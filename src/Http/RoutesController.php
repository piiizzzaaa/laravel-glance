<?php

namespace Piiizzzaaa\Glance\Http;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\PageViews\PageViewDimensions;
use Piiizzzaaa\Glance\PageViews\PageViewPerformance;
use Piiizzzaaa\Glance\PageViews\PageViewQueryParameters;
use Piiizzzaaa\Glance\PageViews\PageViewStore;
use Piiizzzaaa\Glance\PageViews\PageViewTargets;
use Piiizzzaaa\Glance\PageViews\PageViewTitles;
use Piiizzzaaa\Glance\PageViews\RouteDirectory;
use Piiizzzaaa\Glance\PageViews\RouteGroups;

final class RoutesController
{
    public function __invoke(
        Request $request,
        CounterStore $counters,
        PageViewStore $pageViews,
        RouteDirectory $directory,
        RouteGroups $routeGroups,
        DashboardLocale $locale,
        PageViewTargets $targets,
        PageViewTitles $titles,
        PageViewQueryParameters $queryParameters,
        PageViewDimensions $dimensions,
        PageViewPerformance $performance,
    ): View {
        abort_unless(config('glance.preview_enabled'), 404);
        $locale->useRequest($request);

        $query = $request->query('q');
        $search = is_string($query) ? trim($query) : '';
        $targetRules = array_filter(config('glance.page_view_target_parameters', []));
        $groups = $routeGroups->patterns();
        $filters = DashboardFilters::fromRequest($request, $groups);
        $counts = $pageViews->totalsByRoute($filters->from, $filters->through);
        $inScope = $directory->entries($counts ?? [], $groups);

        if ($filters->group !== null) {
            $inScope = array_values(array_filter($inScope, fn (array $entry): bool => $entry['group'] === $filters->group));
        }

        $entries = $directory->search($inScope, $search);
        $targetRoutes = array_intersect(array_column($inScope, 'name'), array_keys($targetRules));
        $matchingNames = array_column($entries, 'name');
        $treeTargets = $targets->forTree($filters->from, $filters->through, $search, $targetRoutes, array_intersect($targetRoutes, $matchingNames));

        if ($search !== '') {
            $visibleNames = array_fill_keys($matchingNames, true) + $treeTargets;
            $entries = array_values(array_filter($inScope, fn (array $entry): bool => isset($visibleNames[$entry['name']])));
        }

        $visibleTargets = array_merge(...array_column($treeTargets, 'paths'));
        $visibleRouteNames = array_column($entries, 'name');
        $measurements = $performance->between($filters->from, $filters->through, $visibleRouteNames, $visibleTargets);
        $comparison = $filters->comparison();
        $previousPerformance = $measurements === [] || $comparison === null ? [] : $performance->between(
            $comparison[0], $comparison[1], $visibleRouteNames, $visibleTargets,
        );
        $targetTitles = $titles->forPaths(
            array_values(array_unique(array_column($visibleTargets, 'route'))),
            array_values(array_unique(array_column($visibleTargets, 'path'))),
            $locale->code(),
        );

        return view('glance::routes', [
            'locale' => $locale,
            'filters' => $filters,
            'dataUpdatedAt' => $counters->latestProcessedAt(),
            'dimensionLabels' => $dimensions->dashboardLabels(),
            'liveEnabled' => CounterBuffer::liveEnabled(),
            'search' => $search,
            'entries' => $entries,
            'tree' => $directory->tree($entries),
            'treeTargets' => $treeTargets,
            'targetRoutes' => array_fill_keys($targetRoutes, true),
            'targetLimit' => PageViewTargets::REPORT_LIMIT,
            'hasCounts' => $counts !== null,
            'routeTitles' => $titles->forPaths($visibleRouteNames, [''], $locale->code()),
            'targetTitles' => $targetTitles,
            'performance' => $measurements,
            'previousPerformance' => $previousPerformance,
            'performanceComparison' => $comparison,
            'hasComparablePerformance' => $this->hasComparablePerformance($measurements, $previousPerformance),
            'queryValues' => $queryParameters->between($filters->from, $filters->through, $search, array_column($inScope, 'name')),
            'groupLabels' => $routeGroups->labels($groups),
        ]);
    }

    private function hasComparablePerformance(array $current, array $previous): bool
    {
        foreach ($current as $route => $paths) {
            foreach ($paths as $path => $metrics) {
                if (isset($metrics['response_ms'], $previous[$route][$path]['response_ms'])
                    || isset($metrics['html_bytes'], $previous[$route][$path]['html_bytes'])) {
                    return true;
                }
            }
        }

        return false;
    }
}
