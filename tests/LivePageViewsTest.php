<?php

namespace Piiizzzaaa\Glance\Tests;

use Illuminate\Http\Request;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\GlanceServiceProvider;
use Piiizzzaaa\Glance\Http\PreviewController;
use RuntimeException;

final class LivePageViewsTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    public function test_live_counter_uses_the_same_redis_operation_as_the_page_view(): void
    {
        config(['glance.enabled' => true, 'glance.preview_enabled' => true]);
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('eval')->once()->withArgs(
            fn (string $script, int $keyCount, string ...$arguments): bool => $keyCount === 5
                && str_contains($script, "redis.call('INCR', KEYS[3])")
                && $arguments[0] === '{glance:pageviews}:pending'
                && $arguments[2] === '{glance:pageviews}:live:'.now()->timestamp
                && $arguments[3] === '{glance:pageviews}:live:ticker'
                && $arguments[4] === '{glance:pageviews}:live:metrics:'.now()->timestamp
                && $arguments[13] === json_encode([now()->getTimestampMs(), 'home', null, 22025, 1234])
                && end($arguments) === '2026-12-07|home',
        );
        Redis::shouldReceive('connection')->once()->with('default')->andReturn($connection);

        app(CounterBuffer::class)->recordPageView('2026-12-07', 'home', [], responseMicros: 22025, htmlBytes: 1234);
    }

    public function test_the_snapshot_reads_exactly_sixty_seconds_and_handles_a_redis_outage(): void
    {
        config(['glance.enabled' => true, 'glance.preview_enabled' => true]);
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));
        $end = now()->timestamp;
        $keys = array_map(fn (int $second): string => '{glance:pageviews}:live:'.$second, range($end - 59, $end));

        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('mget')->once()->with($keys)->andReturn(['2', ...array_fill(0, 58, false), '3']);
        $connection->shouldReceive('mget')->once()->with($keys)->andThrow(new RuntimeException('Redis unavailable'));
        Redis::shouldReceive('connection')->twice()->with('default')->andReturn($connection);

        $controller = app(PreviewController::class);
        $request = Request::create('/glance/live/data');
        $response = $controller->live($request, app(CounterBuffer::class), app('router'));
        $this->assertSame(['total' => 5, 'buckets' => [2, ...array_fill(0, 58, 0), 3]], $response->getData(true));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertSame(503, $controller->live($request, app(CounterBuffer::class), app('router'))->getStatusCode());
    }

    public function test_the_ticker_matches_the_live_window_and_keeps_only_approved_concrete_paths(): void
    {
        config(['glance.enabled' => true, 'glance.preview_enabled' => true]);
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));
        $now = now()->getTimestampMs();
        $router = app('router');
        $router->get('/view/{id}', fn () => 'OK')->name('viewer.show');
        $router->getRoutes()->refreshNameLookups();
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('eval')->once()->andReturn([
            [...array_fill(0, 59, false), '2'],
            [
                json_encode([$now, 'viewer.show', '/view/public', 12500, 640]),
                json_encode([$now, 'viewer.show', null]),
                json_encode([$now - 60000, 'outside', null]),
            ],
            [750000, 30, 24700, 20],
        ]);
        Redis::shouldReceive('connection')->once()->with('default')->andReturn($connection);

        $response = app(PreviewController::class)->live(
            Request::create('/glance/live/data?ticker=1'), app(CounterBuffer::class), $router,
        );
        $this->assertSame([
            ['at' => $now, 'route' => 'viewer.show', 'path' => '/view/public', 'responseMs' => 12.5, 'htmlBytes' => 640],
            ['at' => $now, 'route' => 'viewer.show', 'path' => '/view/{id}', 'responseMs' => null, 'htmlBytes' => null],
        ], $response->getData(true)['visits']);
        $this->assertSame(25, $response->getData(true)['averageResponseMs']);
        $this->assertSame(1235, $response->getData(true)['averageHtmlBytes']);
    }
}
