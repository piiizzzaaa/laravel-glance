<?php

namespace Piiizzzaaa\Glance\Tests;

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\GlanceServiceProvider;
use RuntimeException;

final class HealthTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('glance.preview_enabled', true);
    }

    public function test_worker_state_and_storage_status_survive_a_redis_outage(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'database.default' => 'testing',
        ]);
        $this->withoutMiddleware([Authenticate::class, Authorize::class]);
        $this->artisan('migrate')->assertSuccessful();
        $this->travelTo(now()->setDate(2026, 12, 8)->setTime(12, 0));

        $redis = Mockery::mock(Connection::class);
        $redis->shouldReceive('get')->with('{glance:pageviews}:worker')->twice()
            ->andReturn(json_encode([
                'checked_at' => now()->timestamp,
                'watching' => true,
                'healthy' => true,
                'php_bytes' => 2 * 1048576,
                'rss_bytes' => null,
                'cpu_percent' => 0.25,
            ]));
        $redis->shouldReceive('eval')->withArgs(fn (string $script, int $keys, string $pending, string $processing): bool => $keys === 2
            && $pending === '{glance:pageviews}:pending' && $processing === '{glance:pageviews}:processing')
            ->twice()->andReturn([2, 1, 2000, 1000, 0]);
        $redis->shouldReceive('eval')->withArgs(fn (string $script, int $keys, string $pending, string $processing): bool => $keys === 2
            && $pending === '{glance:events}:pending' && $processing === '{glance:events}:processing')
            ->twice()->andReturn([1, 0, 300, 0, 1]);
        Redis::shouldReceive('connection')->with('default')->twice()->andReturn($redis);
        Redis::shouldReceive('connection')->with('default')->once()->andThrow(new RuntimeException('Redis disconnected'));

        $this->get('/glance/health?lang=en')
            ->assertOk()
            ->assertViewHas('workerStatus', 'running')
            ->assertViewHas('redis', fn (array $report): bool => $report['pending'] === 3 && $report['processing'] === 1
                && $report['bytes'] === 2300 && $report['temporary_bytes'] === 1000 && $report['partial'])
            ->assertSee('2.0 MiB')
            ->assertSee('0.25 %')
            ->assertSee('No run recorded');

        $this->travel(46)->seconds();
        $this->get('/glance/health')->assertOk()->assertViewHas('workerStatus', 'stale');
        $this->get('/glance/health')->assertOk()->assertViewHas('workerStatus', 'unavailable')->assertSee('13 / 13');
    }
}
