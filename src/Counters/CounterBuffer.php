<?php

namespace Piiizzzaaa\Glance\Counters;

use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Piiizzzaaa\Glance\PageViews\PageViewDimensions;

final class CounterBuffer
{
    public const PAGE_VIEWS = 'pageviews';

    public const EVENTS = 'events';

    public const MEASUREMENT_PREFIX = 'measurement:';

    public const DIMENSION_PREFIX = 'dimension:';

    public const ROUTE_DIMENSION_PREFIX = 'route-dimension:';

    public const TARGET_PREFIX = 'target:';

    public const TITLE_PREFIX = 'title:';

    public const QUERY_PREFIX = 'query:';

    public const HOURLY_PREFIX = 'hourly:';

    public const PERFORMANCE_PREFIX = 'performance:';

    private const LIVE_WINDOW_SECONDS = 60;

    private const LIVE_TICKER_LIMIT = 25;

    public static function liveEnabled(): bool
    {
        return config('glance.enabled', false)
            && config('glance.preview_enabled', false)
            && config('glance.live_enabled', true);
    }

    public function increment(string $scope, string $day, string $name): void
    {
        $this->redis()->hincrby($this->key($scope, 'pending'), $day.'|'.$name, 1);
    }

    /**
     * @param  array<string, string>  $dimensions
     * @param  array{title: string, locale: string, observedAt: int}|null  $title
     * @param  array<string, string>  $query
     */
    public function recordPageView(
        string $day,
        string $route,
        array $dimensions,
        ?string $target = null,
        ?array $title = null,
        array $query = [],
        ?int $responseMicros = null,
        ?int $htmlBytes = null,
        ?int $hour = null,
        bool $persistPerformance = false,
    ): void {
        $live = self::liveEnabled();

        $persistPerformance = $persistPerformance && ($responseMicros !== null || $htmlBytes !== null);
        if (! $live && ! $persistPerformance && $dimensions === [] && $target === null && $title === null && $query === [] && $hour === null) {
            $this->increment(self::PAGE_VIEWS, $day, $route);

            return;
        }

        $referrer = $dimensions['referrer'] ?? '';
        unset($dimensions['referrer']);
        $fields = [$day.'|'.$route, ...$this->dimensionFields($day, $dimensions, $route)];
        $doiReferrer = null;
        if (($dimensions['source'] ?? null) === 'doi'
            && in_array('referrer', config('glance.page_view_dimensions', PageViewDimensions::BUILT_IN), true)) {
            $doiReferrer = $referrer === '' || in_array($referrer, PageViewDimensions::DOI_HOSTS, true) ? null : $referrer;
            if ($doiReferrer === null) {
                array_push($fields, ...$this->dimensionFields($day, [PageViewDimensions::DOI_REFERRER => 'unknown'], $route));
            }
        }

        if ($hour !== null) {
            $fields[] = self::HOURLY_PREFIX.json_encode([$day, $hour, $route], JSON_THROW_ON_ERROR);
        }

        if ($target !== null) {
            $fields[] = self::TARGET_PREFIX.json_encode([$day, $route, $target], JSON_THROW_ON_ERROR);
        }

        foreach ($query as $parameter => $value) {
            $fields[] = self::QUERY_PREFIX.json_encode([$day, $route, $target ?? '', $parameter, $value], JSON_THROW_ON_ERROR);
        }

        $titleField = $title === null ? '' : self::TITLE_PREFIX.json_encode([$route, $target ?? '', $title['locale']], JSON_THROW_ON_ERROR);
        $titleValue = $title === null ? '' : json_encode([$title['observedAt'], $title['title']], JSON_THROW_ON_ERROR);
        $keys = [$this->key(self::PAGE_VIEWS, 'pending'), $this->key(self::PAGE_VIEWS, 'referrers:'.$day)];

        $observation = '';
        if ($live) {
            $now = now();
            $keys[] = $this->key(self::PAGE_VIEWS, 'live:'.$now->timestamp);
            $keys[] = $this->key(self::PAGE_VIEWS, 'live:ticker');
            $keys[] = $this->key(self::PAGE_VIEWS, 'live:metrics:'.$now->timestamp);
            $observation = json_encode([$now->getTimestampMs(), $route, $target, $responseMicros, $htmlBytes], JSON_THROW_ON_ERROR);
        }

        $arguments = [
            $referrer, max(0, (int) config('glance.referrer_hosts_per_day', 100)),
            $this->dimensionField($day, 'referrer', $referrer), $this->dimensionField($day, 'referrer', 'other'),
            $titleField, $titleValue,
            $this->dimensionField($day, 'referrer', $referrer, $route),
            $this->dimensionField($day, 'referrer', 'other', $route),
            $observation, self::LIVE_TICKER_LIMIT - 1,
            $responseMicros ?? '', $htmlBytes ?? '',
            $persistPerformance ? self::PERFORMANCE_PREFIX.json_encode([$day, $route, ''], JSON_THROW_ON_ERROR) : '',
            $persistPerformance && $target !== null
                ? self::PERFORMANCE_PREFIX.json_encode([$day, $route, $target], JSON_THROW_ON_ERROR) : '',
            $doiReferrer === null ? '' : $this->dimensionField($day, PageViewDimensions::DOI_REFERRER, $doiReferrer),
            $doiReferrer === null ? '' : $this->dimensionField($day, PageViewDimensions::DOI_REFERRER, $doiReferrer, $route),
            $doiReferrer === null ? '' : $this->dimensionField($day, PageViewDimensions::DOI_REFERRER, 'other'),
            $doiReferrer === null ? '' : $this->dimensionField($day, PageViewDimensions::DOI_REFERRER, 'other', $route),
        ];

        $this->redis()->eval(<<<'LUA'
            if ARGV[1] ~= '' then
                local host = ARGV[1]
                local field = ARGV[3]
                local routeField = ARGV[7]
                local doiField = ARGV[15]
                local doiRouteField = ARGV[16]
                if redis.call('SISMEMBER', KEYS[2], host) == 1 or redis.call('SCARD', KEYS[2]) < tonumber(ARGV[2]) then
                    redis.call('SADD', KEYS[2], host)
                    redis.call('EXPIRE', KEYS[2], 172800)
                else
                    field = ARGV[4]
                    routeField = ARGV[8]
                    doiField = ARGV[17]
                    doiRouteField = ARGV[18]
                end
                redis.call('HINCRBY', KEYS[1], field, 1)
                redis.call('HINCRBY', KEYS[1], routeField, 1)
                if doiField ~= '' then
                    redis.call('HINCRBY', KEYS[1], doiField, 1)
                    redis.call('HINCRBY', KEYS[1], doiRouteField, 1)
                end
            end
            if ARGV[5] ~= '' then
                local previous = redis.call('HGET', KEYS[1], ARGV[5])
                if not previous or cjson.decode(previous)[1] <= cjson.decode(ARGV[6])[1] then
                    redis.call('HSET', KEYS[1], ARGV[5], ARGV[6])
                end
            end
            for index = 13, 14 do
                local prefix = ARGV[index]
                if prefix ~= '' then
                    if ARGV[11] ~= '' then
                        redis.call('HINCRBY', KEYS[1], prefix .. ':response_us', ARGV[11])
                        redis.call('HINCRBY', KEYS[1], prefix .. ':timed', 1)
                    end
                    if ARGV[12] ~= '' then
                        redis.call('HINCRBY', KEYS[1], prefix .. ':html_bytes', ARGV[12])
                        redis.call('HINCRBY', KEYS[1], prefix .. ':sized', 1)
                    end
                end
            end
            for index = 19, #ARGV do
                redis.call('HINCRBY', KEYS[1], ARGV[index], 1)
            end
            if KEYS[3] and redis.call('INCR', KEYS[3]) == 1 then
                redis.call('EXPIRE', KEYS[3], 75)
            end
            if KEYS[4] then
                redis.call('LPUSH', KEYS[4], ARGV[9])
                redis.call('LTRIM', KEYS[4], 0, ARGV[10])
                redis.call('EXPIRE', KEYS[4], 75)
            end
            if KEYS[5] and (ARGV[11] ~= '' or ARGV[12] ~= '') then
                if ARGV[11] ~= '' then
                    redis.call('HINCRBY', KEYS[5], 'micros', ARGV[11])
                    redis.call('HINCRBY', KEYS[5], 'timed', 1)
                end
                if ARGV[12] ~= '' then
                    redis.call('HINCRBY', KEYS[5], 'bytes', ARGV[12])
                    redis.call('HINCRBY', KEYS[5], 'sized', 1)
                end
                redis.call('EXPIRE', KEYS[5], 75)
            end
            LUA, count($keys), ...$keys, ...$arguments, ...$fields);
    }

    /** @return list<int> */
    public function recentPageViews(): array
    {
        return array_map('intval', $this->redis()->mget($this->liveBucketKeys(now()->timestamp)));
    }

    /**
     * @return array{buckets: list<int>, visits: list<array{at: int, route: string, path: string|null, responseMs: float|null, htmlBytes: int|null}>, averageResponseMs: float|null, averageHtmlBytes: float|null}
     */
    public function liveSnapshot(): array
    {
        $now = now();
        $buckets = $this->liveBucketKeys($now->timestamp);
        $metrics = $this->liveBucketKeys($now->timestamp, 'live:metrics:');
        $keys = [$this->key(self::PAGE_VIEWS, 'live:ticker'), ...$buckets, ...$metrics];
        $arguments = [...$keys, self::LIVE_TICKER_LIMIT - 1, count($buckets) + 1];
        [$buckets, $records, $totals] = $this->redis()->eval(<<<'LUA'
            local lastBucket = tonumber(ARGV[2])
            local totals = {0, 0, 0, 0}
            for index = lastBucket + 1, #KEYS do
                local metrics = redis.call('HMGET', KEYS[index], 'micros', 'timed', 'bytes', 'sized')
                for field = 1, 4 do
                    totals[field] = totals[field] + (tonumber(metrics[field]) or 0)
                end
            end
            return {redis.call('MGET', unpack(KEYS, 2, lastBucket)), redis.call('LRANGE', KEYS[1], 0, ARGV[1]), totals}
            LUA, count($keys), ...$arguments);
        $cutoff = ($now->timestamp - self::LIVE_WINDOW_SECONDS + 1) * 1000;
        $visits = [];

        foreach ($records as $record) {
            [$at, $route, $path, $micros, $bytes] = array_pad(json_decode($record, true, flags: JSON_THROW_ON_ERROR), 5, null);
            if ($at >= $cutoff) {
                $visits[] = [
                    'at' => $at, 'route' => $route, 'path' => $path,
                    'responseMs' => $micros === null ? null : $micros / 1000, 'htmlBytes' => $bytes,
                ];
            }
        }

        [$micros, $timed, $bytes, $sized] = $totals;

        return [
            'buckets' => array_map('intval', $buckets), 'visits' => $visits,
            'averageResponseMs' => $timed > 0 ? $micros / $timed / 1000 : null,
            'averageHtmlBytes' => $sized > 0 ? $bytes / $sized : null,
        ];
    }

    /** @return list<string> */
    private function liveBucketKeys(int $current, string $prefix = 'live:'): array
    {
        return array_map(fn (int $second): string => $this->key(self::PAGE_VIEWS, $prefix.$second),
            range($current - self::LIVE_WINDOW_SECONDS + 1, $current));
    }

    /**
     * @param  array<string, string>  $dimensions
     */
    public function recordClientDimensions(string $day, string $nonce, int $ttl, array $dimensions, ?string $route = null): void
    {
        $this->redis()->eval(<<<'LUA'
            if redis.call('SET', KEYS[2], '1', 'NX', 'EX', tonumber(ARGV[1])) then
                for index = 2, #ARGV do
                    redis.call('HINCRBY', KEYS[1], ARGV[index], 1)
                end
            end
            LUA, 2, $this->key(self::PAGE_VIEWS, 'pending'), $this->key(self::PAGE_VIEWS, 'signal:'.$nonce),
            $ttl, ...$this->dimensionFields($day, $dimensions, $route));
    }

    /**
     * @param  array<string, string>  $dimensions
     * @return list<string>
     */
    private function dimensionFields(string $day, array $dimensions, ?string $route = null): array
    {
        $fields = [];

        foreach ($dimensions as $dimension => $value) {
            $fields[] = $this->dimensionField($day, $dimension, $value);
            if ($route !== null) {
                $fields[] = $this->dimensionField($day, $dimension, $value, $route);
            }
        }

        return $fields;
    }

    private function dimensionField(string $day, string $dimension, string $value, ?string $route = null): string
    {
        return $route === null
            ? self::DIMENSION_PREFIX.json_encode([$day, $dimension, $value], JSON_THROW_ON_ERROR)
            : self::ROUTE_DIMENSION_PREFIX.json_encode([$day, $route, $dimension, $value], JSON_THROW_ON_ERROR);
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
     * @return array{id: string, claimedAt: int, counts: array<string, int|string>}|null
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
            redis.call('HSETNX', KEYS[2], 'claimed_at', ARGV[2])
            return redis.call('HGETALL', KEYS[2])
            LUA, 2, $this->key($scope, 'pending'), $this->key($scope, 'processing'), (string) Str::uuid(), now()->timestamp);

        if ($fields === []) {
            return null;
        }

        $batch = array_column(array_chunk($fields, 2), 1, 0);
        $id = $batch['batch_id'];
        $claimedAt = (int) $batch['claimed_at'];
        unset($batch['batch_id'], $batch['claimed_at']);

        foreach ($batch as $key => $value) {
            if ($scope !== self::PAGE_VIEWS || ! str_starts_with($key, self::TITLE_PREFIX)) {
                $batch[$key] = (int) $value;
            }
        }

        return ['id' => $id, 'claimedAt' => $claimedAt, 'counts' => $batch];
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

    public function publishWorkerSnapshot(array $snapshot): void
    {
        $this->redis()->setex($this->key(self::PAGE_VIEWS, 'worker'), 7 * 86400, json_encode($snapshot, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array{worker: array|null, pending: int, processing: int, bytes: int|null, temporary_bytes: int|null, partial: bool}
     */
    public function health(): array
    {
        $redis = $this->redis();
        $snapshot = $redis->get($this->key(self::PAGE_VIEWS, 'worker'));
        $worker = is_string($snapshot) ? json_decode($snapshot, true) : null;
        $report = [
            'worker' => is_array($worker) && isset($worker['checked_at'], $worker['watching'], $worker['healthy']) ? $worker : null,
            'pending' => 0,
            'processing' => 0,
            'bytes' => 0,
            'temporary_bytes' => 0,
            'partial' => false,
        ];

        foreach ([self::PAGE_VIEWS, self::EVENTS] as $scope) {
            [$pending, $processing, $bytes, $temporary, $complete] = $redis->eval(<<<'LUA'
                local pending = redis.call('HLEN', KEYS[1])
                local processing = redis.call('HLEN', KEYS[2])
                    - redis.call('HEXISTS', KEYS[2], 'batch_id') - redis.call('HEXISTS', KEYS[2], 'claimed_at')
                local probe = redis.pcall('MEMORY', 'USAGE', KEYS[1])
                if type(probe) == 'table' and probe.err then
                    return { pending, processing, -1, -1, 0 }
                end

                local prefix = string.sub(KEYS[1], 1, -8)
                local pattern = string.gsub(prefix, '([\\%*%?%[%]])', '\\%1') .. '*'
                local cursor, keys, bytes, temporary = '0', 0, 0, 0
                local seen = {}
                for iteration = 1, 8 do
                    local scan = redis.pcall('SCAN', cursor, 'MATCH', pattern, 'COUNT', 200)
                    if scan.err then
                        return { pending, processing, -1, -1, 0 }
                    end
                    cursor = scan[1]
                    for _, key in ipairs(scan[2]) do
                        if not seen[key] then
                            if keys == 1500 then
                                return { pending, processing, bytes, temporary, 0 }
                            end
                            seen[key] = true
                            keys = keys + 1
                            local size = redis.call('MEMORY', 'USAGE', key) or 0
                            bytes = bytes + size
                            local state = string.sub(key, #prefix + 1)
                            if string.match(state, '^live:') or string.match(state, '^signal:') or string.match(state, '^referrers:') then
                                temporary = temporary + size
                            end
                        end
                    end
                    if cursor == '0' then
                        break
                    end
                end
                return { pending, processing, bytes, temporary, cursor == '0' and 1 or 0 }
                LUA, 2, $this->key($scope, 'pending'), $this->key($scope, 'processing'));

            $report['pending'] += $pending;
            $report['processing'] += $processing;
            $report['bytes'] = $bytes < 0 || $report['bytes'] === null ? null : $report['bytes'] + $bytes;
            $report['temporary_bytes'] = $temporary < 0 || $report['temporary_bytes'] === null ? null : $report['temporary_bytes'] + $temporary;
            $report['partial'] = $report['partial'] || ! $complete;
        }

        return $report;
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
