<?php

namespace Piiizzzaaa\Glance\Tests;

use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Mockery;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\GlanceServiceProvider;
use Piiizzzaaa\Glance\PageViews\PageViewStore;
use RuntimeException;

final class PageViewsTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    public function test_only_successful_html_gets_are_counted_by_route_name(): void
    {
        config(['glance.enabled' => true]);
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));
        Route::get('/tracked', fn () => response('OK'))->middleware('glance.pageview')->name('tracked');
        Route::get('/failed', fn () => response('Unavailable', 503))->middleware('glance.pageview')->name('failed');
        Route::get('/json', fn () => ['status' => 'ok'])->middleware('glance.pageview')->name('json');

        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('hincrby')
            ->once()
            ->with('{glance:pageviews}:pending', '2026-12-07|tracked', 1);
        Redis::shouldReceive('connection')->once()->with('default')->andReturn($connection);

        $this->get('/tracked?ignored=value')->assertOk();
        $this->head('/tracked')->assertOk();
        $this->get('/failed')->assertStatus(503);
        $this->get('/json')->assertOk();
    }

    public function test_the_host_response_survives_redis_failure(): void
    {
        config(['glance.enabled' => true]);
        Route::get('/tracked', fn () => response('OK'))->middleware('glance.pageview')->name('tracked');
        Redis::shouldReceive('connection')->once()->andThrow(new RuntimeException('Redis unavailable'));

        $this->get('/tracked')->assertOk()->assertSeeText('OK');
    }

    public function test_applying_the_same_batch_again_keeps_the_daily_count(): void
    {
        config(['database.default' => 'testing']);
        $this->artisan('migrate')->assertSuccessful();
        $store = app(PageViewStore::class);
        $today = now()->toDateString();
        $count = [$today.'|home' => 2];

        $store->store('8c7d940f-7687-4098-8dcb-012e3a9c394a', $count);
        $store->store('8c7d940f-7687-4098-8dcb-012e3a9c394a', $count);
        $store->store('217cf8bc-a82a-41f0-81d4-d7ce86ac2a43', $count);

        $this->assertSame(4, $store->today());
    }

    public function test_group_report_classifies_existing_counts_using_the_first_match(): void
    {
        config(['database.default' => 'testing']);
        $this->artisan('migrate')->assertSuccessful();
        $store = app(PageViewStore::class);
        $today = now()->toDateString();
        $store->store('8c7d940f-7687-4098-8dcb-012e3a9c394a', [
            $today.'|home' => 3,
            $today.'|search.index' => 5,
            $today.'|search.help' => 2,
            $today.'|other' => 4,
            now()->subDay()->toDateString().'|home' => 11,
        ]);

        $report = $store->todayByGroup([
            'Home' => ['home'],
            'Search help' => ['search.help'],
            'Search' => ['search.*'],
            'Content' => ['articles.*'],
        ]);

        $this->assertSame([
            'total' => 14,
            'groups' => ['Home' => 3, 'Search help' => 2, 'Search' => 5, 'Content' => 0],
            'ungrouped' => 4,
        ], $report);
        $this->assertSame($store->today(), $report['total']);
    }

    public function test_daily_report_fills_empty_days_and_keeps_each_groups_daily_counts(): void
    {
        config(['database.default' => 'testing']);
        $this->artisan('migrate')->assertSuccessful();
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));
        $today = now()->toImmutable();
        $store = app(PageViewStore::class);
        $store->store('8c7d940f-7687-4098-8dcb-012e3a9c394a', [
            '2026-11-30|home' => 80,
            '2026-12-01|home' => 2,
            '2026-12-01|search.index' => 4,
            '2026-12-01|other' => 1,
            '2026-12-07|search.index' => 3,
            '2026-12-08|home' => 90,
        ]);

        $report = $store->dailyReport($today->subDays(6), $today, [
            'Home' => ['home'],
            'Search' => ['search.*'],
        ]);

        $this->assertSame([
            '2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04',
            '2026-12-05', '2026-12-06', '2026-12-07',
        ], array_keys($report));
        $this->assertSame([7, 0, 0, 0, 0, 0, 3], array_column($report, 'total'));
        $this->assertSame([4, 0, 0, 0, 0, 0, 3], array_column(array_column($report, 'groups'), 'Search'));
        $this->assertSame(1, $report['2026-12-01']['ungrouped']);
    }
}
