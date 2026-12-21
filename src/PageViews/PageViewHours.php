<?php

namespace Piiizzzaaa\Glance\PageViews;

use Carbon\CarbonImmutable;
use Piiizzzaaa\Glance\GlanceDatabase;

final class PageViewHours
{
    /**
     * @param  (callable(string): bool)|null  $includesRoute
     * @return array{totals: array<string, int>, counts: array<string, int|null>}|null
     */
    public function report(CarbonImmutable $from, CarbonImmutable $through, ?callable $includesRoute, bool $requireCoverage = false): ?array
    {
        $first = $this->firstObservation();
        $firstKey = $first === null ? null : sprintf('%s %02d', $first->day, $first->hour);
        if ($firstKey === null || $firstKey > $through->format('Y-m-d H')
            || ($requireCoverage && $firstKey > $from->format('Y-m-d H'))) {
            return null;
        }

        $counts = [];
        for ($hour = $from; $hour <= $through; $hour = $hour->addUTCHours()) {
            // The stored local hour is shared by both occurrences when clocks go back.
            $key = $hour->format('Y-m-d H');
            $counts[$key] = $key < $firstKey ? null : 0;
        }

        $totals = [];
        $rows = GlanceDatabase::connection()->table('glance_page_view_hours')
            ->whereBetween('day', [$from->toDateString(), $through->toDateString()])
            ->cursor();
        foreach ($rows as $row) {
            $key = sprintf('%s %02d', $row->day, $row->hour);
            if (isset($counts[$key]) && ($includesRoute === null || $includesRoute($row->route))) {
                $counts[$key] += (int) $row->views;
                $totals[$row->route] = ($totals[$row->route] ?? 0) + (int) $row->views;
            }
        }
        arsort($totals);

        return ['totals' => $totals, 'counts' => $counts];
    }

    /** @param  list<string>|null  $routes
     * @return array<int, int|null>|null
     */
    public function forDay(CarbonImmutable $day, ?array $routes): ?array
    {
        $first = $this->firstObservation();
        $date = $day->toDateString();

        if ($first === null || $date < $first->day) {
            return null;
        }

        $now = now();
        $fromHour = $date === $first->day ? (int) $first->hour : 0;
        $throughHour = $date === $now->toDateString() ? $now->hour : 23;
        $counts = $this->totals($day, $day, $routes);
        $result = array_fill(0, 24, null);

        $end = $day->addDay()->timestamp;
        for ($timestamp = $day->timestamp; $timestamp < $end; $timestamp += 3600) {
            $hour = CarbonImmutable::createFromTimestamp($timestamp, $day->timezone)->hour;
            if ($hour >= $fromHour && $hour <= $throughHour) {
                $result[$hour] = $counts[$hour] ?? 0;
            }
        }

        return $result;
    }

    /** @param  list<string>|null  $routes
     * @return array<int, float|null>|null
     */
    public function averages(CarbonImmutable $from, CarbonImmutable $through, ?array $routes): ?array
    {
        $first = $this->firstObservation();

        if ($first === null) {
            return null;
        }

        $from = $from->max(CarbonImmutable::parse($first->day)->addDay());
        $through = $through->min(now()->toImmutable()->yesterday());

        if ($from > $through) {
            return null;
        }

        $counts = $this->totals($from, $through, $routes);
        $occurrences = array_fill(0, 24, 0);

        for ($day = $from; $day <= $through; $day = $day->addDay()) {
            $end = $day->addDay()->timestamp;
            for ($timestamp = $day->timestamp; $timestamp < $end; $timestamp += 3600) {
                $hour = CarbonImmutable::createFromTimestamp($timestamp, $day->timezone)->hour;
                $occurrences[$hour]++;
            }
        }

        return array_map(
            static fn (int $hour, int $n): ?float => $n === 0 ? null : ($counts[$hour] ?? 0) / $n,
            array_keys($occurrences), $occurrences,
        );
    }

    private function firstObservation(): ?object
    {
        return GlanceDatabase::schema()->hasTable('glance_page_view_hours')
            ? GlanceDatabase::connection()->table('glance_page_view_hours')->orderBy('day')->orderBy('hour')->first(['day', 'hour'])
            : null;
    }

    /** @param  list<string>|null  $routes
     * @return array<int, int>
     */
    private function totals(CarbonImmutable $from, CarbonImmutable $through, ?array $routes): array
    {
        $query = GlanceDatabase::connection()->table('glance_page_view_hours')->whereBetween('day', [$from->toDateString(), $through->toDateString()]);

        if ($routes !== null) {
            $query->whereIn('route', $routes);
        }

        return $query->selectRaw('hour, SUM(views) AS total')->groupBy('hour')->pluck('total', 'hour')
            ->map(static fn ($value): int => (int) $value)->all();
    }
}
