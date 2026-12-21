<?php

namespace Piiizzzaaa\Glance\Http;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\Events\EventCatalog;
use Piiizzzaaa\Glance\Events\EventMeasurements;
use Piiizzzaaa\Glance\PageViews\DimensionTotals;
use Piiizzzaaa\Glance\PageViews\PageViewDimensions;
use Piiizzzaaa\Glance\PageViews\PageViewStore;
use Piiizzzaaa\Glance\PageViews\PageViewHours;
use Piiizzzaaa\Glance\PageViews\RouteGroups;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class PreviewController
{
    public function __invoke(
        Request $request,
        PageViewStore $pageViews,
        PageViewHours $hours,
        CounterStore $counters,
        EventMeasurements $measurements,
        EventCatalog $events,
        RouteGroups $routeGroups,
        DashboardLocale $locale,
        Router $router,
        PageViewDimensions $dimensions,
        DimensionTotals $dimensionTotals,
    ): View {
        abort_unless(config('glance.preview_enabled'), 404);
        $locale->useRequest($request);

        $groups = $routeGroups->patterns();
        $eventLabels = array_map(static fn (array $event): string => $event['label'], $events->definitions());
        $measurementDefinitions = array_intersect_key(config('glance.event_measurements', []), $eventLabels);
        $filters = DashboardFilters::fromRequest($request, $groups);
        $selectedGroup = $filters->group;
        $customDimensions = $dimensions->definitions();
        $dimensionLabels = $dimensions->dashboardLabels();
        $dimensionNames = array_keys($dimensionLabels);
        $reportFrom = $filters->from;
        $firstRecorded = $pageViews->firstRecordedDay();

        if ($reportFrom->diffInDays($filters->through) > 366) {
            $firstDay = $firstRecorded ?? $filters->through;
            $reportFrom = $reportFrom->max($firstDay->min($filters->through));
        }

        $includesRoute = $selectedGroup === null ? null
            : fn (string $route): bool => RouteGroups::matchGroup($route, $groups) === $selectedGroup;
        $hourRange = config('glance.hourly_enabled', true) ? $filters->hourRange() : null;
        $hourReport = $hourRange === null ? null : $hours->report($hourRange[0], $hourRange[1], $includesRoute);
        $dailyRoutes = $pageViews->totalsByRoute($filters->from, $filters->through);
        if ($includesRoute !== null && $dailyRoutes !== null) {
            $dailyRoutes = array_filter($dailyRoutes, $includesRoute, ARRAY_FILTER_USE_KEY);
        }
        $routeTotals = $hourReport['totals'] ?? $dailyRoutes;
        $groupReport = $routeTotals === null || $selectedGroup !== null ? null : array_fill_keys(array_keys($groups), 0);
        $ungrouped = 0;
        if ($groupReport !== null) {
            foreach ($routeTotals as $name => $count) {
                $group = RouteGroups::matchGroup((string) $name, $groups);
                if ($group === null) {
                    $ungrouped += $count;
                } else {
                    $groupReport[$group] += $count;
                }
            }
        }

        $unit = $hourReport === null ? DashboardPeriodChart::unit($filters, hourly: false) : 'hour';
        $trend = match (true) {
            $hourReport !== null => DashboardPeriodChart::hours($hourReport['counts'], $locale),
            $routeTotals === null => [],
            default => DashboardPeriodChart::bars($reportFrom, $filters->through, $unit, $pageViews->totalsByDay(
                $reportFrom, $filters->through, $selectedGroup === null ? null : array_keys($dailyRoutes ?? []),
            ), $locale),
        };
        $comparison = $filters->coveredComparison($firstRecorded);
        if ($hourReport !== null && $filters->customComparison === null) {
            [$from, $through] = $filters->hourComparison();
            $previousRoutes = in_array(null, $hourReport['counts'], true) ? null
                : ($hours->report($from, $through, $includesRoute, requireCoverage: true)['totals'] ?? null);
        } else {
            $previousRoutes = $comparison === null ? null : $pageViews->totalsByRoute(...$comparison);
        }
        $previousGroups = [];
        foreach ($previousRoutes ?? [] as $name => $count) {
            $group = RouteGroups::matchGroup((string) $name, $groups) ?? '';
            $previousGroups[$group] = ($previousGroups[$group] ?? 0) + $count;
        }

        $topRoutes = [];

        foreach (array_slice($routeTotals ?? [], 0, 5, true) as $name => $views) {
            $path = $router->getRoutes()->getByName((string) $name)?->uri();
            $topRoutes[] = [
                'name' => $name,
                'path' => $path === null ? null : '/'.ltrim($path, '/'),
                'views' => $views,
                'previous' => $previousRoutes === null ? null : ($previousRoutes[$name] ?? 0),
            ];
        }
        $eventComparison = $eventLabels === [] ? null : $filters->coveredComparison($counters->firstRecordedEventDay());

        return view('glance::preview', [
            'recordingEnabled' => config('glance.enabled', false),
            'liveEnabled' => CounterBuffer::liveEnabled(),
            'filters' => $filters,
            'dataUpdatedAt' => $counters->latestProcessedAt($eventLabels !== []),
            'pageViewsTotal' => $routeTotals === null ? null : array_sum($routeTotals),
            'previousPageViewsTotal' => $previousRoutes === null ? null : ($selectedGroup === null
                ? array_sum($previousRoutes) : ($previousGroups[$selectedGroup] ?? 0)),
            'previousGroups' => $previousRoutes === null ? null : $previousGroups,
            'groupReport' => $groupReport,
            'ungrouped' => $ungrouped,
            'groupLabels' => $routeGroups->labels($groups),
            'trend' => $trend,
            'unit' => $unit,
            'hourlyWindow' => $hourReport !== null,
            'partialHourlyWindow' => $hourReport !== null && in_array(null, $hourReport['counts'], true),
            'topRoutes' => $topRoutes,
            'dimensionLabels' => $dimensionLabels,
            'customDimensions' => $customDimensions,
            'dimensionReport' => $dimensionNames === [] ? [] : $dimensionTotals->between(
                $filters->from, $filters->through, $dimensionNames, $selectedGroup === null ? null : array_keys($dailyRoutes ?? []),
            ),
            'eventLabels' => $eventLabels,
            'eventCounts' => $eventLabels === [] ? null : $counters->eventsBetween($filters->from, $filters->through, array_keys($eventLabels)),
            'previousEventCounts' => $eventComparison === null ? null : $counters->eventsBetween($eventComparison[0], $eventComparison[1], array_keys($eventLabels)),
            'eventMeasurements' => $measurementDefinitions === [] ? [] : $measurements->between($filters->from, $filters->through, $measurementDefinitions),
            'locale' => $locale,
        ]);
    }

    public function livePage(
        Request $request,
        DashboardLocale $locale,
        RouteGroups $routeGroups,
        PageViewDimensions $dimensions,
        CounterBuffer $buffer,
        Router $router,
    ): View|JsonResponse {
        if ($request->expectsJson()) {
            return $this->live($request, $buffer, $router);
        }

        abort_unless(CounterBuffer::liveEnabled(), 404);
        $locale->useRequest($request);

        return view('glance::live', [
            'filters' => DashboardFilters::fromRequest($request, $routeGroups->patterns()),
            'liveEnabled' => true,
            'dimensionLabels' => $dimensions->dashboardLabels(),
            'locale' => $locale,
        ]);
    }

    public function live(Request $request, CounterBuffer $buffer, Router $router): JsonResponse
    {
        abort_unless(CounterBuffer::liveEnabled(), 404);

        $headers = ['Cache-Control' => 'private, no-store'];

        try {
            $snapshot = $request->boolean('ticker')
                ? $buffer->liveSnapshot()
                : ['buckets' => $buffer->recentPageViews()];
        } catch (Throwable) {
            return response()->json(['available' => false], 503, $headers);
        }

        $response = ['total' => array_sum($snapshot['buckets'])] + $snapshot;
        if (isset($response['visits'])) {
            $response['capturedAt'] = now()->getTimestampMs();
            $response['visits'] = array_map(static function (array $visit) use ($router): array {
                $template = $router->getRoutes()->getByName($visit['route'])?->uri();
                $visit['path'] ??= $template === null ? null : '/'.ltrim($template, '/');

                return $visit;
            }, $response['visits']);
        }

        return response()->json($response, 200, $headers);
    }

    public function liveScript(): BinaryFileResponse
    {
        abort_unless(CounterBuffer::liveEnabled(), 404);

        return response()->file(__DIR__.'/../../resources/js/live.js', [
            'Content-Type' => 'text/javascript; charset=UTF-8',
            'Cache-Control' => 'private, no-cache',
        ]);
    }

    public function dashboardAsset(Request $request, string $asset): BinaryFileResponse
    {
        abort_unless(config('glance.preview_enabled'), 404);

        [$path, $contentType] = match ($asset) {
            'dashboard.css' => ['resources/css/dashboard.css', 'text/css; charset=UTF-8'],
            'dashboard.js' => ['resources/js/dashboard.js', 'text/javascript; charset=UTF-8'],
            'glance_light.png', 'glance_dark.png',
            'glance_light_horizontal.png', 'glance_dark_horizontal.png' => [$asset, 'image/png'],
            default => abort(404),
        };

        $response = response()->file(__DIR__.'/../../'.$path, [
            'Content-Type' => $contentType,
            'Cache-Control' => 'private, no-cache',
        ]);
        $response->isNotModified($request);

        return $response;
    }

    public function logo(Request $request): BinaryFileResponse
    {
        return $this->dashboardAsset($request, 'glance_light.png');
    }
}
