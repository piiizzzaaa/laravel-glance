<?php

namespace Piiizzzaaa\Glance\Http;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\PageViews\DimensionTotals;
use Piiizzzaaa\Glance\PageViews\Geography;
use Piiizzzaaa\Glance\PageViews\PageViewDimensions;
use Piiizzzaaa\Glance\PageViews\PageViewHours;
use Piiizzzaaa\Glance\PageViews\PageViewStore;
use Piiizzzaaa\Glance\PageViews\RouteGroups;

final class PageViewsController
{
    public function __invoke(
        Request $request,
        DashboardLocale $locale,
        RouteGroups $routeGroups,
        PageViewStore $views,
        PageViewHours $hours,
        PageViewDimensions $dimensions,
        DimensionTotals $dimensionTotals,
        CounterStore $counters,
        Router $router,
    ): View {
        abort_unless(config('glance.preview_enabled'), 404);
        $locale->useRequest($request);

        $groups = $routeGroups->patterns();
        $groupLabels = $routeGroups->labels($groups);
        $filters = DashboardFilters::fromRequest($request, $groups, withGeography: true);
        $countries = Geography::codes($filters->geography);
        $includesRoute = $filters->group === null ? null
            : fn (string $route): bool => RouteGroups::matchGroup($route, $groups) === $filters->group;
        $hourRange = $countries === null && config('glance.hourly_enabled', true) ? $filters->hourRange() : null;
        $hourReport = $hourRange === null ? null : $hours->report($hourRange[0], $hourRange[1], $includesRoute);
        $totals = $hourReport['totals'] ?? $views->totalsByRoute($filters->from, $filters->through, $countries);
        if ($totals !== null && $includesRoute !== null && $hourReport === null) {
            $totals = array_filter($totals, $includesRoute, ARRAY_FILTER_USE_KEY);
        }

        $routeNames = $filters->group === null ? null : array_keys($totals ?? []);
        $firstRecorded = $countries === null ? $views->firstRecordedDay()
            : $dimensionTotals->firstRecordedDay(Geography::DIMENSION, byRoute: true);
        $comparison = $filters->coveredComparison($firstRecorded);
        if ($hourReport !== null && $filters->customComparison === null) {
            [$from, $through] = $filters->hourComparison();
            $previousTotals = in_array(null, $hourReport['counts'], true) ? null
                : ($hours->report($from, $through, $includesRoute, requireCoverage: true)['totals'] ?? null);
        } else {
            $previousTotals = $comparison === null ? null : $views->totalsByRoute($comparison[0], $comparison[1], $countries);
            if ($previousTotals !== null && $includesRoute !== null) {
                $previousTotals = array_filter($previousTotals, $includesRoute, ARRAY_FILTER_USE_KEY);
            }
        }
        $firstDay = $filters->from;
        if ($firstDay->diffInDays($filters->through) > 366) {
            $firstDay = $firstDay->max($firstRecorded?->min($filters->through) ?? $filters->through);
        }
        $days = $totals === null || $hourReport !== null ? [] : $views->totalsByDay($firstDay, $filters->through, $routeNames, $countries);
        $unit = $hourReport !== null ? 'hour' : DashboardPeriodChart::unit($filters, hourly: $countries === null && $filters->period !== 'day');
        $hourly = config('glance.hourly_enabled', true);
        $series = $totals === null ? [] : match ($unit) {
            'hour' => $hourReport === null ? $this->hourBars($hours->forDay($filters->from, $routeNames))
                : DashboardPeriodChart::hours($hourReport['counts'], $locale),
            default => DashboardPeriodChart::bars($firstDay, $filters->through, $unit, $days, $locale),
        };
        $hourProfile = $countries !== null || $filters->period === 'day' || $unit === 'hour' ? [] : $this->hourBars($hours->averages($filters->from, $filters->through, $routeNames));
        $weekdayProfile = $this->weekdayBars($firstDay, $filters->through, $firstRecorded, $days, $locale);

        $topRoutes = [];
        $groupTotals = [];
        foreach (array_slice($totals ?? [], 0, 8, true) as $name => $count) {
            $route = $router->getRoutes()->getByName((string) $name);
            $topRoutes[] = [
                'label' => $route === null ? (string) $name : '/'.ltrim($route->uri(), '/'),
                'detail' => (string) $name,
                'value' => $count,
                'previous' => $previousTotals === null ? null : ($previousTotals[$name] ?? 0),
                'url' => $countries === null ? route('glance.routes', $filters->query() + ['q' => $name], absolute: false) : null,
            ];
        }
        if ($filters->group === null) {
            foreach ($totals ?? [] as $name => $count) {
                $group = RouteGroups::matchGroup((string) $name, $groups) ?? '';
                $groupTotals[$group] = ($groupTotals[$group] ?? 0) + $count;
            }
            arsort($groupTotals);
        }
        $previousGroups = [];
        if ($filters->group === null) {
            foreach ($previousTotals ?? [] as $name => $count) {
                $group = RouteGroups::matchGroup((string) $name, $groups) ?? '';
                $previousGroups[$group] = ($previousGroups[$group] ?? 0) + $count;
            }
        }
        $groupBars = [];
        foreach ($groupTotals as $group => $count) {
            $groupBars[] = [
                'label' => $group === '' ? $locale->text('ungrouped_routes') : $locale->label($groupLabels[$group]),
                'value' => $count,
                'previous' => $previousTotals === null ? null : ($previousGroups[$group] ?? 0),
                'url' => $group === '' ? null : route('glance.page-views', ['group' => $group] + $filters->query(), absolute: false),
            ];
        }

        return view('glance::page-views', [
            'locale' => $locale,
            'filters' => $filters,
            'groupLabels' => $groupLabels,
            'liveEnabled' => CounterBuffer::liveEnabled(),
            'dimensionLabels' => $dimensions->dashboardLabels(),
            'dataUpdatedAt' => $counters->latestProcessedAt(),
            'total' => $totals === null ? null : array_sum($totals),
            'previousTotal' => $previousTotals === null ? null : array_sum($previousTotals),
            'unit' => $unit,
            'hourlyWindow' => $hourReport !== null,
            'partialHourlyWindow' => $hourReport !== null && in_array(null, $hourReport['counts'], true),
            'series' => $series,
            'topRoutes' => $topRoutes,
            'groupBars' => $groupBars,
            'hasHourlyProfile' => $countries === null && $filters->period !== 'day' && $unit !== 'hour' && ($hourly || $hourProfile !== []),
            'hourProfile' => $hourProfile,
            'weekdayProfile' => $weekdayProfile,
        ]);
    }

    private function hourBars(?array $counts): array
    {
        return $counts === null ? [] : array_map(
            static fn (int $hour, int|float|null $value): array => ['label' => sprintf('%02d:00', $hour), 'value' => $value],
            array_keys($counts),
            $counts,
        );
    }

    private function weekdayBars(CarbonImmutable $from, CarbonImmutable $through, ?CarbonImmutable $firstRecorded, array $counts, DashboardLocale $locale): array
    {
        if ($firstRecorded === null) {
            return [];
        }

        $from = $from->max($firstRecorded->addDay());
        $through = $through->min(now()->toImmutable()->yesterday());
        if ($from > $through || $from->diffInDays($through) < 6) {
            return [];
        }

        $bars = array_fill(1, 7, ['label' => '', 'sum' => 0, 'days' => 0]);
        for ($day = $from; $day <= $through; $day = $day->addDay()) {
            $weekday = $day->isoWeekday();
            $bars[$weekday]['label'] = $locale->date($day->toDateString(), 'ddd');
            $bars[$weekday]['sum'] += $counts[$day->toDateString()] ?? 0;
            $bars[$weekday]['days']++;
        }

        return array_values(array_map(
            static fn (array $bar): array => ['label' => $bar['label'], 'value' => $bar['sum'] / $bar['days']],
            $bars,
        ));
    }
}
