<?php

namespace Piiizzzaaa\Glance\Tests;

use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Gate;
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

    protected function defineEnvironment($app): void
    {
        $app['config']->set('glance.page_view_dimensions', []);
        $app['config']->set('glance.hourly_enabled', false);
        $app['config']->set('glance.performance_enabled', false);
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

    public function test_automatic_capture_tracks_public_web_routes_once_and_skips_internal_routes(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'session.driver' => 'array',
            'glance.enabled' => true,
            'glance.page_view_exclude_routes' => ['news.embargoed'],
            'glance.page_view_exclude_paths' => ['/private/*'],
        ]);
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));
        Gate::define('view-documents', fn (?object $user): bool => true);
        Route::middleware('web')->group(function (): void {
            Route::get('/welcome', fn () => response('OK'))->name('welcome');
            Route::get('/explicit', fn () => response('OK'))->middleware('glance.pageview')->name('explicit');
            Route::get('/private/draft', fn () => response('OK'))->name('draft');
            Route::get('/news/embargoed', fn () => response('OK'))->name('news.embargoed');
            Route::get('/irregular', fn () => response('OK'))->middleware('can:view-documents')->name('documents');
            Route::get('/admin/cms', fn () => response('OK'))->name('control-panel');
            Route::get('/tool-panel', fn () => response('OK'))->name('filament.operations.pages.dashboard');
            Route::get('/unnamed', fn () => response('OK'));
            Route::get('/cached-unnamed', fn () => response('OK'))->name('generated::test');
        });
        Route::get('/outside-web', fn () => response('OK'))->name('outside');

        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('hincrby')->once()->with('{glance:pageviews}:pending', '2026-12-07|welcome', 1);
        $connection->shouldReceive('hincrby')->once()->with('{glance:pageviews}:pending', '2026-12-07|explicit', 1);
        Redis::shouldReceive('connection')->twice()->with('default')->andReturn($connection);

        foreach (['/welcome', '/explicit', '/private/draft', '/news/embargoed', '/irregular', '/admin/cms', '/tool-panel', '/unnamed', '/cached-unnamed', '/outside-web'] as $path) {
            $this->get($path)->assertOk();
        }

        $this->get('/welcome', ['Sec-Purpose' => 'prefetch;prerender'])->assertOk();
        $this->get('/welcome', ['X-Livewire-Navigate' => '1'])->assertOk();
    }

    public function test_manual_mode_tracks_only_explicit_middleware_and_respects_host_exclusions(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'session.driver' => 'array',
            'glance.enabled' => true,
            'glance.page_view_mode' => 'manual',
            'glance.page_view_exclude_routes' => ['excluded'],
        ]);
        Route::middleware('web')->group(function (): void {
            Route::get('/home', fn () => response('OK'))->name('home');
            Route::get('/admin/allowed', fn () => response('OK'))->middleware('glance.pageview')->name('allowed');
            Route::get('/excluded', fn () => response('OK'))->middleware('glance.pageview')->name('excluded');
        });

        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('hincrby')->once()->with('{glance:pageviews}:pending', now()->toDateString().'|allowed', 1);
        Redis::shouldReceive('connection')->once()->with('default')->andReturn($connection);

        $this->get('/home')->assertOk();
        $this->get('/admin/allowed')->assertOk();
        $this->get('/excluded')->assertOk();

        $this->artisan('glance:routes')
            ->expectsOutputToContain('Manual mode without opt-in')
            ->expectsOutputToContain('Eligible (explicit middleware)')
            ->expectsOutputToContain('Host exclusion')
            ->assertSuccessful();
    }

    public function test_inclusion_lists_support_routes_paths_and_groups_and_yield_to_any_exclusion(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'session.driver' => 'array',
            'glance.enabled' => true,
            'glance.route_groups' => [
                'reports' => ['reports.*'],
                'restricted' => ['reports.private'],
            ],
            'glance.page_view_include_routes' => ['named'],
            'glance.page_view_include_paths' => ['/read/*'],
            'glance.page_view_include_groups' => ['reports'],
            'glance.page_view_exclude_routes' => ['files.private'],
            'glance.page_view_exclude_paths' => ['/cms', '/cms/*'],
            'glance.page_view_exclude_groups' => ['restricted'],
        ]);
        Route::middleware('web')->group(function (): void {
            Route::get('/named', fn () => response('OK'))->name('named');
            Route::get('/read/a', fn () => response('OK'))->name('files.public');
            Route::get('/read/b', fn () => response('OK'))->name('files.private');
            Route::get('/other', fn () => response('OK'))->name('other');
            Route::get('/cms/browse', fn () => response('OK'))->middleware('glance.pageview')->name('reports.legacy');
            Route::get('/report/private', fn () => response('OK'))->middleware('glance.pageview')->name('reports.private');
        });
        Route::get('/panel/reports', fn () => response('OK'))->name('reports.public');

        $day = now()->toDateString();
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('hincrby')->once()->with('{glance:pageviews}:pending', $day.'|named', 1);
        $connection->shouldReceive('hincrby')->once()->with('{glance:pageviews}:pending', $day.'|files.public', 1);
        $connection->shouldReceive('hincrby')->once()->with('{glance:pageviews}:pending', $day.'|reports.public', 1);
        Redis::shouldReceive('connection')->times(3)->with('default')->andReturn($connection);

        foreach (['/named', '/read/a', '/read/b', '/other', '/cms/browse', '/report/private'] as $path) {
            $this->get($path)->assertOk();
        }

        config(['glance.page_view_mode' => 'manual']);
        $this->get('/panel/reports')->assertOk();

        $this->artisan('glance:routes')
            ->expectsOutputToContain('Eligible (configured inclusion)')
            ->expectsOutputToContain('Not on inclusion list')
            ->expectsOutputToContain('Host exclusion (route name)')
            ->expectsOutputToContain('Host exclusion (path)')
            ->expectsOutputToContain('Host exclusion (group restricted)')
            ->assertSuccessful();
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
        $this->assertSame(['search.index' => 7, 'home' => 2, 'other' => 1], $store->totalsByRoute($today->subDays(6), $today));
    }
}
