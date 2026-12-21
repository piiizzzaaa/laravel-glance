<?php

namespace Piiizzzaaa\Glance\PageViews;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Piiizzzaaa\Glance\GlanceDatabase;

final class DimensionTotals
{
    /**
     * @param  list<string>  $dimensions
     * @param  list<string>|null  $routes
     * @return array<string, array<string, int>>|null
     */
    public function between(CarbonImmutable $from, CarbonImmutable $through, array $dimensions, ?array $routes = null): ?array
    {
        $query = $this->observations($from, $through, $dimensions, $routes);
        if ($query === null) {
            return null;
        }

        $counts = $query->selectRaw('dimension, value, SUM(views) AS total')
            ->groupBy('dimension', 'value')
            ->orderByDesc('total')
            ->orderBy('value')
            ->get();

        $report = array_fill_keys($dimensions, []);

        foreach ($counts as $row) {
            if (count($report[$row->dimension]) < 8) {
                $report[$row->dimension][$row->value] = (int) $row->total;
            }
        }

        return $report;
    }

    /**
     * @param  list<string>|null  $routes
     * @param  string|list<string>|null  $value
     * @return array{total: int, distinct: int, ranked: array<string, int>, days: array<string, int>, topRoutes: array<string, int>|null}|null
     */
    public function trafficReport(
        CarbonImmutable $from, CarbonImmutable $through, string $dimension, ?array $routes, string|array|null $value,
        bool $includeTopRoutes = true,
    ): ?array {
        $observations = $this->observations($from, $through, [$dimension], $routes);
        if ($observations === null) {
            return null;
        }

        $totals = (clone $observations)->selectRaw('value, SUM(views) AS total')->groupBy('value');
        $summary = GlanceDatabase::connection()->query()->fromSub($totals, 'value_totals')->selectRaw(
            'SUM(total) AS views, COUNT(CASE WHEN value <> ? THEN 1 END) AS named_values',
            ['other'],
        )->first();
        $ranked = (clone $totals)->orderByDesc('total')->orderBy('value')
            ->when(in_array($dimension, ['source', 'referrer'], true), fn (Builder $query) => $query->limit(25))
            ->pluck('total', 'value');
        $days = $observations->when($value !== null, fn (Builder $query) => $query->whereIn('value', (array) $value))
            ->selectRaw('day, SUM(views) AS total')->groupBy('day')->orderBy('day')->pluck('total', 'day');

        $routeObservations = $includeTopRoutes ? $this->observations($from, $through, [$dimension], $routes, byRoute: true) : null;
        $topRoutes = $routeObservations?->when($value !== null, fn (Builder $query) => $query->whereIn('value', (array) $value))
            ->selectRaw('route, SUM(views) AS total')->groupBy('route')
            ->orderByDesc('total')->orderBy('route')->limit(8)->pluck('total', 'route');

        return [
            'total' => (int) $summary->views,
            'distinct' => (int) $summary->named_values,
            'ranked' => $ranked->map(static fn ($count): int => (int) $count)->all(),
            'days' => $days->map(static fn ($count): int => (int) $count)->all(),
            'topRoutes' => $topRoutes?->map(static fn ($count): int => (int) $count)->all(),
        ];
    }

    public function firstRecordedDay(string $dimension, bool $byRoute): ?CarbonImmutable
    {
        $table = $byRoute ? 'glance_page_view_route_dimensions' : 'glance_page_view_dimensions';
        $day = GlanceDatabase::schema()->hasTable($table) ? GlanceDatabase::connection()->table($table)->where('dimension', $dimension)->min('day') : null;

        return $day === null ? null : CarbonImmutable::parse($day);
    }

    /** @param list<string>|null $routes
     *  @return array{total: int, domains: array<string, int>}
     */
    public function doiReferrers(CarbonImmutable $from, CarbonImmutable $through, ?array $routes): array
    {
        $rows = $this->observations($from, $through, ['source', PageViewDimensions::DOI_REFERRER], $routes)
            ?->where(fn (Builder $query) => $query->where('dimension', PageViewDimensions::DOI_REFERRER)->orWhere('value', 'doi'))
            ->selectRaw('dimension, value, SUM(views) AS total')->groupBy('dimension', 'value')
            ->orderByDesc('total')->orderBy('value')->get()->groupBy('dimension');

        return [
            'total' => (int) ($rows['source'][0]->total ?? 0),
            'domains' => ($rows[PageViewDimensions::DOI_REFERRER] ?? collect())
                ->pluck('total', 'value')->map(static fn ($count): int => (int) $count)->all(),
        ];
    }

    /**
     * @param  list<string>|null  $routes
     * @param  string|list<string>|null  $value
     * @param  list<string>  $topRouteNames Routes displayed in the primary report.
     * @return array{total: int, selected: int, distinct: int, values: array<string, int>, routes: array<string, int>|null}|null
     */
    public function trafficComparison(
        CarbonImmutable $from,
        CarbonImmutable $through,
        string $dimension,
        ?array $routes,
        string|array|null $value,
        array $topRouteNames,
        bool $compareRoutes,
    ): ?array {
        $observations = $this->observations($from, $through, [$dimension], $routes);
        if ($observations === null) {
            return null;
        }

        $values = $observations->selectRaw('value, SUM(views) AS total')->groupBy('value')
            ->pluck('total', 'value')->map(static fn ($count): int => (int) $count)->all();
        $selected = $value === null ? $values : array_intersect_key($values, array_flip((array) $value));
        $routeTotals = null;
        if ($compareRoutes && $topRouteNames !== []) {
            $routeTotals = $this->observations($from, $through, [$dimension], $routes, byRoute: true)
                ?->whereIn('route', $topRouteNames)
                ->when($value !== null, fn (Builder $query) => $query->whereIn('value', (array) $value))
                ->selectRaw('route, SUM(views) AS total')->groupBy('route')
                ->pluck('total', 'route')->map(static fn ($count): int => (int) $count)->all();
        }

        return [
            'total' => array_sum($values),
            'selected' => array_sum($selected),
            'distinct' => count(array_diff_key($values, ['other' => true])),
            'values' => $values,
            'routes' => $routeTotals,
        ];
    }

    private function observations(CarbonImmutable $from, CarbonImmutable $through, array $dimensions, ?array $routes, bool $byRoute = false): ?Builder
    {
        $table = $byRoute || $routes !== null ? 'glance_page_view_route_dimensions' : 'glance_page_view_dimensions';
        if (! GlanceDatabase::schema()->hasTable($table)) {
            return null;
        }

        return GlanceDatabase::connection()->table($table)
            ->whereBetween('day', [$from->toDateString(), $through->toDateString()])
            ->whereIn('dimension', $dimensions)
            ->when($routes !== null, fn (Builder $query) => $query->whereIn('route', $routes));
    }
}
