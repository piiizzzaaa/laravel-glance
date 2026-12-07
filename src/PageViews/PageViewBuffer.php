<?php

namespace Piiizzzaaa\Glance\PageViews;

use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

final class PageViewBuffer
{
    public function increment(string $day, string $route): void
    {
        $this->redis()->hincrby($this->key('pending'), $day.'|'.$route, 1);
    }

    /**
     * @return array{id: string, counts: array<string, int>}|null
     */
    public function claim(): ?array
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
            LUA, 2, $this->key('pending'), $this->key('processing'), (string) Str::uuid());

        if ($fields === []) {
            return null;
        }

        $batch = array_column(array_chunk($fields, 2), 1, 0);
        $id = $batch['batch_id'];
        unset($batch['batch_id']);

        return ['id' => $id, 'counts' => array_map('intval', $batch)];
    }

    public function acknowledge(string $id): void
    {
        $this->redis()->eval(<<<'LUA'
            if redis.call('HGET', KEYS[1], 'batch_id') == ARGV[1] then
                return redis.call('DEL', KEYS[1])
            end
            return 0
            LUA, 1, $this->key('processing'), $id);
    }

    private function redis(): Connection
    {
        return Redis::connection(config('glance.redis_connection', 'default'));
    }

    private function key(string $state): string
    {
        return '{'.config('glance.redis_prefix', 'glance').':pageviews}:'.$state;
    }
}
