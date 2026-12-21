<?php

namespace Piiizzzaaa\Glance\PageViews;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\GlanceDatabase;

final class PageViewStore
{
    public function __construct(private readonly CounterStore $counters) {}

    /**
     * @param  array<string, int>  $counts
     */
    public function store(string $id, array $counts): void
    {
        $this->counters->store(CounterBuffer::PAGE_VIEWS, $id, $counts);
    }

    public function today(): ?int
    {
        $query = $this->pageViewsQuery();

        return $query === null ? null : (int) $query->where('day', now()->toDateString())->sum('views');
    }

    public function firstRecordedDay(): ?CarbonImmutable
    {
        $day = $this->pageViewsQuery()?->min('day');

        return $day === null ? null : CarbonImmutable::parse($day);
    }

    /**
     * @return array<string, int>|null
     */
    public function totalsByRoute(CarbonImmutable $from, CarbonImmutable $through, ?array $countries = null): ?array
    {
        return $this->pageViewsQuery($countries)?->whereBetween('day', [$from->toDateString(), $through->toDateString()])
            ->selectRaw('route, SUM(views) AS total')
            ->groupBy('route')
            ->orderByDesc('total')
            ->orderBy('route')
            ->pluck('total', 'route')
            ->map(static fn ($views): int => (int) $views)
            ->all();
    }

    /** @param list<string>|null $routes
     * @return array<string, int>
     */
    public function totalsByDay(CarbonImmutable $from, CarbonImmutable $through, ?array $routes, ?array $countries = null): array
    {
        $query = $this->pageViewsQuery($countries)?->whereBetween('day', [$from->toDateString(), $through->toDateString()]);

        if ($routes !== null) {
            $query?->whereIn('route', $routes);
        }

        return $query?->selectRaw('day, SUM(views) AS total')->groupBy('day')
            ->pluck('total', 'day')->map(static fn ($value): int => (int) $value)->all() ?? [];
    }

    /**
     * @param  array<string, list<string>>  $groups
     * @return array{total: int, groups: array<string, int>, ungrouped: int}|null
     */
    public function todayByGroup(array $groups): ?array
    {
        $today = now()->toImmutable();

        return $this->dailyReport($today, $today, $groups)[$today->toDateString()] ?? null;
    }

    /**
     * @param  array<string, list<string>>  $groups
     * @return array<string, array{total: int, groups: array<string, int>, ungrouped: int}>|null
     */
    public function dailyReport(CarbonImmutable $from, CarbonImmutable $through, array $groups): ?array
    {
        $query = $this->pageViewsQuery();

        if ($query === null) {
            return null;
        }

        $report = [];
        $groupTotals = array_fill_keys(array_keys($groups), 0);
        $lastDay = $through->startOfDay();

        for ($day = $from->startOfDay(); $day <= $lastDay; $day = $day->addDay()) {
            $report[$day->toDateString()] = ['total' => 0, 'groups' => $groupTotals, 'ungrouped' => 0];
        }

        $rows = $query->whereBetween('day', [$from->toDateString(), $through->toDateString()])
            ->get(['day', 'route', 'views']);

        foreach ($rows as $row) {
            $views = (int) $row->views;
            $report[$row->day]['total'] += $views;

            $group = RouteGroups::matchGroup($row->route, $groups);

            if ($group === null) {
                $report[$row->day]['ungrouped'] += $views;
            } else {
                $report[$row->day]['groups'][$group] += $views;
            }
        }

        return $report;
    }

    private function pageViewsQuery(?array $countries = null): ?Builder
    {
        $table = $countries === null ? 'glance_page_views' : 'glance_page_view_route_dimensions';
        if (! GlanceDatabase::schema()->hasTable($table)) {
            return null;
        }

        return $countries === null ? GlanceDatabase::connection()->table($table) : GlanceDatabase::connection()->table($table)
            ->where('dimension', Geography::DIMENSION)
            ->whereIn('value', $countries);
    }
}
