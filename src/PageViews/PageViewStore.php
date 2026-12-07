<?php

namespace Piiizzzaaa\Glance\PageViews;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;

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

            foreach ($groups as $label => $patterns) {
                if (Str::is($patterns, $row->route)) {
                    $report[$row->day]['groups'][$label] += $views;

                    continue 2;
                }
            }

            $report[$row->day]['ungrouped'] += $views;
        }

        return $report;
    }

    private function pageViewsQuery(): ?Builder
    {
        if (! Schema::hasTable('glance_page_views')) {
            return null;
        }

        return DB::table('glance_page_views');
    }
}
