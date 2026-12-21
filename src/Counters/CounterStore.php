<?php

namespace Piiizzzaaa\Glance\Counters;

use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Piiizzzaaa\Glance\GlanceDatabase;

final class CounterStore
{
    public function __construct(private readonly Retention $retention) {}

    /**
     * @param  array<string, int|string>  $counts
     */
    public function store(string $scope, string $id, array $counts, ?int $claimedAt = null): void
    {
        [$table, $batches, $dimension, $counter] = match ($scope) {
            CounterBuffer::PAGE_VIEWS => ['glance_page_views', 'glance_page_view_batches', 'route', 'views'],
            CounterBuffer::EVENTS => ['glance_events', 'glance_event_batches', 'name', 'occurrences'],
        };

        $connection = GlanceDatabase::connection();

        $connection->transaction(function () use ($connection, $scope, $table, $batches, $dimension, $counter, $id, $counts, $claimedAt): void {
            if ($claimedAt !== null && $claimedAt < $this->retention->receiptCutoff()) {
                return;
            }

            $timestamp = now()->timestamp;
            if ($connection->table($batches)->insertOrIgnore([
                'id' => $id, 'claimed_at' => $claimedAt ?? $timestamp, 'processed_at' => $timestamp,
            ]) === 0) {
                return;
            }

            $cutoff = $claimedAt === null ? null : $this->retention->firstDay();
            $firstDay = $cutoff?->toDateString();
            $performance = [];

            foreach ($counts as $key => $count) {
                if ($scope === CounterBuffer::PAGE_VIEWS && str_starts_with($key, CounterBuffer::PERFORMANCE_PREFIX)) {
                    $separator = strrpos($key, ':');
                    $prefixLength = strlen(CounterBuffer::PERFORMANCE_PREFIX);
                    $identity = substr($key, $prefixLength, $separator - $prefixLength);
                    $metric = substr($key, $separator + 1);
                    $performance[$identity][$metric] = (int) $count;

                    continue;
                }

                if ($scope === CounterBuffer::PAGE_VIEWS && str_starts_with($key, CounterBuffer::TITLE_PREFIX)) {
                    [$route, $path, $locale] = json_decode(
                        substr($key, strlen(CounterBuffer::TITLE_PREFIX)), true, flags: JSON_THROW_ON_ERROR,
                    );
                    [$observedAt, $title] = json_decode($count, true, flags: JSON_THROW_ON_ERROR);

                    if ($cutoff !== null && $observedAt < $cutoff->getTimestampMs()) {
                        continue;
                    }

                    $identity = ['route' => $route, 'path' => $path, 'locale' => $locale];
                    $values = ['title' => $title, 'observed_at' => $observedAt];

                    if ($connection->table('glance_page_titles')->insertOrIgnore($identity + $values) === 0) {
                        $connection->table('glance_page_titles')->where($identity)
                            ->where('observed_at', '<=', $observedAt)->update($values);
                    }

                    continue;
                }

                if ($scope === CounterBuffer::PAGE_VIEWS && str_starts_with($key, CounterBuffer::TARGET_PREFIX)) {
                    [$day, $route, $path] = json_decode(
                        substr($key, strlen(CounterBuffer::TARGET_PREFIX)), true, flags: JSON_THROW_ON_ERROR,
                    );
                    $this->increment($connection, 'glance_page_view_targets', [
                        'day' => $day, 'route' => $route, 'path' => $path,
                    ], 'views', $count, $firstDay);

                    continue;
                }

                if ($scope === CounterBuffer::PAGE_VIEWS && str_starts_with($key, CounterBuffer::QUERY_PREFIX)) {
                    [$day, $route, $path, $parameter, $value] = json_decode(
                        substr($key, strlen(CounterBuffer::QUERY_PREFIX)), true, flags: JSON_THROW_ON_ERROR,
                    );
                    $this->increment($connection, 'glance_page_view_query_values', [
                        'day' => $day, 'route' => $route, 'path' => $path, 'parameter' => $parameter, 'value' => $value,
                    ], 'views', $count, $firstDay);

                    continue;
                }

                if ($scope === CounterBuffer::PAGE_VIEWS && str_starts_with($key, CounterBuffer::DIMENSION_PREFIX)) {
                    [$day, $name, $value] = json_decode(
                        substr($key, strlen(CounterBuffer::DIMENSION_PREFIX)), true, flags: JSON_THROW_ON_ERROR,
                    );
                    $this->increment($connection, 'glance_page_view_dimensions', [
                        'day' => $day, 'dimension' => $name, 'value' => $value,
                    ], 'views', $count, $firstDay);

                    continue;
                }

                if ($scope === CounterBuffer::PAGE_VIEWS && str_starts_with($key, CounterBuffer::ROUTE_DIMENSION_PREFIX)) {
                    [$day, $route, $name, $value] = json_decode(
                        substr($key, strlen(CounterBuffer::ROUTE_DIMENSION_PREFIX)), true, flags: JSON_THROW_ON_ERROR,
                    );
                    $this->increment($connection, 'glance_page_view_route_dimensions', [
                        'day' => $day, 'route' => $route, 'dimension' => $name, 'value' => $value,
                    ], 'views', $count, $firstDay);

                    continue;
                }

                if ($scope === CounterBuffer::PAGE_VIEWS && str_starts_with($key, CounterBuffer::HOURLY_PREFIX)) {
                    [$day, $hour, $route] = json_decode(
                        substr($key, strlen(CounterBuffer::HOURLY_PREFIX)), true, flags: JSON_THROW_ON_ERROR,
                    );
                    $this->increment($connection, 'glance_page_view_hours', [
                        'day' => $day, 'hour' => $hour, 'route' => $route,
                    ], 'views', $count, $firstDay);

                    continue;
                }

                if ($scope === CounterBuffer::EVENTS && str_starts_with($key, CounterBuffer::MEASUREMENT_PREFIX)) {
                    [$day, $name, $measurement, $upperBound] = json_decode(
                        substr($key, strlen(CounterBuffer::MEASUREMENT_PREFIX)), true, flags: JSON_THROW_ON_ERROR,
                    );
                    $this->increment($connection, 'glance_event_measurements', [
                        'day' => $day, 'name' => $name, 'measurement' => $measurement, 'upper_bound' => $upperBound,
                    ], 'occurrences', $count, $firstDay);

                    continue;
                }

                [$day, $name] = explode('|', $key, 2);
                $this->increment($connection, $table, ['day' => $day, $dimension => $name], $counter, $count, $firstDay);
            }

            ksort($performance);
            foreach ($performance as $key => $metrics) {
                [$day, $route, $path] = json_decode($key, true, flags: JSON_THROW_ON_ERROR);
                if ($firstDay !== null && $day < $firstDay) {
                    continue;
                }

                $identity = ['day' => $day, 'route' => $route, 'path' => $path];
                $connection->table('glance_page_view_performance')->insertOrIgnore($identity);
                $connection->table('glance_page_view_performance')->where($identity)->incrementEach($metrics);
            }
        }, 3);
    }

    public function latestProcessedAt(bool $includeEvents = false): ?CarbonImmutable
    {
        $tables = $includeEvents ? ['glance_page_view_batches', 'glance_event_batches'] : ['glance_page_view_batches'];

        return $this->latestBatchFor($tables);
    }

    public function latestEventBatchAt(): ?CarbonImmutable
    {
        return $this->latestBatchFor(['glance_event_batches']);
    }

    private function latestBatchFor(array $tables): ?CarbonImmutable
    {
        $latest = null;

        foreach ($tables as $table) {
            if (! GlanceDatabase::schema()->hasColumn($table, 'processed_at')) {
                continue;
            }

            $timestamp = GlanceDatabase::connection()->table($table)->max('processed_at');
            if ($timestamp !== null && ($latest === null || (int) $timestamp > $latest)) {
                $latest = (int) $timestamp;
            }
        }

        return $latest === null ? null : CarbonImmutable::createFromTimestamp($latest, config('app.timezone'));
    }

    /**
     * @param  array<string, int|string>  $identity
     */
    private function increment(Connection $connection, string $table, array $identity, string $counter, int $count, ?string $firstDay): void
    {
        if ($firstDay !== null && $identity['day'] < $firstDay) {
            return;
        }

        $connection->table($table)->insertOrIgnore($identity + [$counter => 0]);
        $connection->table($table)->where($identity)->increment($counter, $count);
    }

    /**
     * @param  list<string>  $names
     * @return array<string, int>|null
     */
    public function eventsToday(array $names): ?array
    {
        $today = now()->toImmutable();

        return $this->eventsBetween($today, $today, $names);
    }

    /**
     * @param  list<string>  $names
     * @return array<string, int>|null
     */
    public function eventsBetween(CarbonImmutable $from, CarbonImmutable $through, array $names): ?array
    {
        $counts = $this->eventQuery($from, $through, $names)
            ?->selectRaw('name, SUM(occurrences) AS total')
            ->groupBy('name')
            ->pluck('total', 'name')
            ->all();

        return $counts === null ? null : array_replace(array_fill_keys($names, 0), array_map('intval', $counts));
    }

    /**
     * @param  list<string>  $names
     * @return array<string, int>
     */
    public function eventDaysBetween(CarbonImmutable $from, CarbonImmutable $through, array $names): array
    {
        $counts = $this->eventQuery($from, $through, $names)
            ?->selectRaw('day, SUM(occurrences) AS total')
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day')
            ->all();

        return array_map('intval', $counts ?? []);
    }

    public function firstRecordedEventDay(): ?CarbonImmutable
    {
        $day = GlanceDatabase::schema()->hasTable('glance_events') ? GlanceDatabase::connection()->table('glance_events')->min('day') : null;

        return $day === null ? null : CarbonImmutable::parse($day);
    }

    private function eventQuery(CarbonImmutable $from, CarbonImmutable $through, array $names): ?Builder
    {
        return GlanceDatabase::schema()->hasTable('glance_events') ? GlanceDatabase::connection()->table('glance_events')
            ->whereBetween('day', [$from->toDateString(), $through->toDateString()])
            ->whereIn('name', $names) : null;
    }
}
