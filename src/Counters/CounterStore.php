<?php

namespace Piiizzzaaa\Glance\Counters;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class CounterStore
{
    /**
     * @param  array<string, int>  $counts
     */
    public function store(string $scope, string $id, array $counts): void
    {
        [$table, $batches, $dimension, $counter] = match ($scope) {
            CounterBuffer::PAGE_VIEWS => ['glance_page_views', 'glance_page_view_batches', 'route', 'views'],
            CounterBuffer::EVENTS => ['glance_events', 'glance_event_batches', 'name', 'occurrences'],
        };

        $connection = DB::connection();

        $connection->transaction(function () use ($connection, $scope, $table, $batches, $dimension, $counter, $id, $counts): void {
            if ($connection->table($batches)->insertOrIgnore(['id' => $id]) === 0) {
                return;
            }

            foreach ($counts as $key => $count) {
                if ($scope === CounterBuffer::EVENTS && str_starts_with($key, CounterBuffer::MEASUREMENT_PREFIX)) {
                    [$day, $name, $measurement, $upperBound] = json_decode(
                        substr($key, strlen(CounterBuffer::MEASUREMENT_PREFIX)), true, flags: JSON_THROW_ON_ERROR,
                    );
                    $this->increment($connection, 'glance_event_measurements', [
                        'day' => $day, 'name' => $name, 'measurement' => $measurement, 'upper_bound' => $upperBound,
                    ], 'occurrences', $count);

                    continue;
                }

                [$day, $name] = explode('|', $key, 2);
                $this->increment($connection, $table, ['day' => $day, $dimension => $name], $counter, $count);
            }
        }, 3);
    }

    /**
     * @param  array<string, int|string>  $identity
     */
    private function increment(Connection $connection, string $table, array $identity, string $counter, int $count): void
    {
        $connection->table($table)->insertOrIgnore($identity + [$counter => 0]);
        $connection->table($table)->where($identity)->increment($counter, $count);
    }

    /**
     * @param  list<string>  $names
     * @return array<string, int>|null
     */
    public function eventsToday(array $names): ?array
    {
        if (! Schema::hasTable('glance_events')) {
            return null;
        }

        $counts = DB::table('glance_events')
            ->where('day', now()->toDateString())
            ->whereIn('name', $names)
            ->pluck('occurrences', 'name')
            ->all();

        return array_replace(array_fill_keys($names, 0), array_map('intval', $counts));
    }
}
