<?php

namespace Piiizzzaaa\Glance\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\Authorize;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\GlanceServiceProvider;

final class DashboardComparisonTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('glance.preview_enabled', true);
    }

    public function test_page_view_and_event_comparisons_keep_the_same_report_filters(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'database.default' => 'testing',
            'glance.route_groups' => ['catalog' => ['books.*']],
            'glance.events' => [
                'download.pdf' => 'PDF downloads',
                'interaction.viewer' => 'External viewer',
            ],
        ]);
        $this->withoutMiddleware([Authenticate::class, Authorize::class]);
        $this->artisan('migrate')->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2026-12-11 12:00'));

        $store = app(CounterStore::class);
        $store->store(CounterBuffer::PAGE_VIEWS, 'compare-views', [
            '2026-12-09|books.show' => 6,
            '2026-12-10|books.show' => 2,
            '2026-12-10|books.index' => 3,
            '2026-12-10|home' => 20,
            '2026-12-11|books.show' => 8,
            '2026-12-11|books.index' => 3,
            '2026-12-11|home' => 50,
        ]);
        $store->store(CounterBuffer::EVENTS, 'compare-events', [
            '2026-12-09|download.pdf' => 12,
            '2026-12-10|download.pdf' => 7,
            '2026-12-10|interaction.viewer' => 3,
            '2026-12-11|download.pdf' => 4,
            '2026-12-11|interaction.viewer' => 40,
        ]);

        $this->get('/glance?period=day&group=catalog&lang=en')
            ->assertOk()
            ->assertViewHas('pageViewsTotal', 11)
            ->assertViewHas('previousPageViewsTotal', 5)
            ->assertSee('metric-trend--up')
            ->assertSee("+120\u{00a0}%")
            ->assertSee('metric-trend--flat')
            ->assertSee("0\u{00a0}%");

        $this->get('/glance/page-views?period=day&group=catalog&compare_from=2026-12-09&compare_to=2026-12-09&lang=en')
            ->assertOk()
            ->assertViewHas('total', 11)
            ->assertViewHas('previousTotal', 6)
            ->assertSee('name="compare_from" value="2026-12-09"', escape: false)
            ->assertSee('Use previous period');

        $this->get('/glance/events?period=day&event_type=download&event=download.pdf&lang=en')
            ->assertOk()
            ->assertViewHas('total', 4)
            ->assertViewHas('previousTotal', 7)
            ->assertSee('metric-trend--down')
            ->assertSee("−42.9\u{00a0}%");

        $this->get('/glance/page-views?period=day&date=2026-12-09&lang=en')
            ->assertOk()
            ->assertViewHas('previousTotal', null)
            ->assertDontSee('metric-trend--');
    }

    public function test_traffic_comparison_preserves_selected_families_and_routes_for_both_dates(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'database.default' => 'testing',
            'glance.route_groups' => ['catalog' => ['books.*']],
        ]);
        $this->withoutMiddleware([Authenticate::class, Authorize::class]);
        $this->artisan('migrate')->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2026-12-11 12:00'));

        app(CounterStore::class)->store(CounterBuffer::PAGE_VIEWS, 'compare-client-traffic', [
            '2026-12-10|books.show' => 6,
            '2026-12-10|books.old' => 2,
            '2026-12-10|home' => 20,
            '2026-12-11|books.show' => 10,
            '2026-12-11|home' => 40,
            'route-dimension:["2026-12-10","books.show","browser","Safari"]' => 4,
            'route-dimension:["2026-12-10","books.show","browser","Edge"]' => 2,
            'route-dimension:["2026-12-10","books.old","browser","Safari"]' => 2,
            'route-dimension:["2026-12-10","home","browser","Safari"]' => 20,
            'route-dimension:["2026-12-11","books.show","browser","Safari"]' => 7,
            'route-dimension:["2026-12-11","books.show","browser","Chrome"]' => 3,
            'route-dimension:["2026-12-11","home","browser","Safari"]' => 40,
            'dimension:["2026-12-09","referrer","library.example"]' => 8,
            'dimension:["2026-12-09","referrer","other"]' => 2,
            'dimension:["2026-12-11","referrer","library.example"]' => 4,
            'dimension:["2026-12-11","referrer","search.example"]' => 8,
        ]);

        $this->get('/glance/traffic/browser?period=day&group=catalog&value=Safari,Chrome&lang=en')
            ->assertOk()
            ->assertViewHas('previousTraffic', fn (array $previous): bool => $previous['selected'] === 6
                && $previous['total'] === 8 && $previous['routes'] === ['books.show' => 4])
            ->assertSee("+66.7\u{00a0}%")
            ->assertSee("+150\u{00a0}%")
            ->assertSee('↑ New')
            ->assertSee('Comparison period');

        $this->get('/glance/traffic/browser?period=day&group=catalog&value=Edge&lang=en')
            ->assertOk()
            ->assertSee("−100\u{00a0}%");

        $this->get('/glance/traffic/referrer?period=day&value=library.example&compare_from=2026-12-09&compare_to=2026-12-09&lang=en')
            ->assertOk()
            ->assertViewHas('previousTraffic', fn (array $previous): bool => $previous['distinct'] === 1
                && $previous['selected'] === 8 && $previous['routes'] === null)
            ->assertSee("+100\u{00a0}%")
            ->assertSee("−50\u{00a0}%");
    }
}
