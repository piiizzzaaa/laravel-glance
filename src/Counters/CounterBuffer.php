<?php

namespace Piiizzzaaa\Glance\Counters;

use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

final class CounterBuffer
{
    public const PAGE_VIEWS = 'pageviews';

    public const EVENTS = 'events';

    public const MEASUREMENT_PREFIX = 'measurement:';

    public function increment(string $scope, string $day, string $name): void
    {
        $this->redis()->hincrby($this->key($scope, 'pending'), $day.'|'.$name, 1);
    }

    /**
     * @param  array<string, int>  $buckets
     */
    public function recordEventMeasurements(string $day, string $name, array $buckets): void
    {
        $fields = [$day.'|'.$name];

        foreach ($buckets as $measurement => $upperBound) {
            $fields[] = self::MEASUREMENT_PREFIX.json_encode([$day, $name, $measurement, $upperBound], JSON_THROW_ON_ERROR);
        }

        $this->redis()->eval(<<<'LUA'
            for _, field in ipairs(ARGV) do
                redis.call('HINCRBY', KEYS[1], field, 1)
            end
            LUA, 1, $this->key(self::EVENTS, 'pending'), ...$fields);
    }

    /**
     * @return array{id: string, counts: array<string, int>}|null
     */
    public function claim(string $scope): ?array
    {
        $fields = $this->redis()->eval(<<<'LUA'
            if redis.call('EXISTS', KEYS[2]) == 0 then
                if redis.call('EXISTS', KEYS[1]) == 0 then
                    return {}
                end
                redis.call('RENAME', KEYS[1], KEYS[2])
                redis.call('HSET', KEYS[2], 'batch_id', ARGV[1])
            end
            return redis.call('HGETALL', KEYS[2])
            LUA, 2, $this->key($scope, 'pending'), $this->key($scope, 'processing'), (string) Str::uuid());

        if ($fields === []) {
            return null;
        }

        $batch = array_column(array_chunk($fields, 2), 1, 0);
        $id = $batch['batch_id'];
        unset($batch['batch_id']);

        return ['id' => $id, 'counts' => array_map('intval', $batch)];
    }

    public function acknowledge(string $scope, string $id): void
    {
        $this->redis()->eval(<<<'LUA'
            if redis.call('HGET', KEYS[1], 'batch_id') == ARGV[1] then
                return redis.call('DEL', KEYS[1])
            end
            return 0
            LUA, 1, $this->key($scope, 'processing'), $id);
    }

    private function redis(): Connection
    {
        return Redis::connection(config('glance.redis_connection', 'default'));
    }

    private function key(string $scope, string $state): string
    {
        return '{'.config('glance.redis_prefix', 'glance').':'.$scope.'}:'.$state;
    }
}
