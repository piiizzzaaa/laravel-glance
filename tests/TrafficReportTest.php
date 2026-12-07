<?php

namespace Piiizzzaaa\Glance\Tests;

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\Authorize;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\GlanceServiceProvider;

final class TrafficReportTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('glance.preview_enabled', true);
    }

    public function test_the_reports_share_filters_and_use_separate_denominators(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'database.default' => 'testing',
            'glance.route_groups' => ['catalog' => ['books.*']],
        ]);
        $this->withoutMiddleware([Authenticate::class, Authorize::class]);
        $this->artisan('migrate')->assertSuccessful();
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));
        app(CounterStore::class)->store(CounterBuffer::PAGE_VIEWS, 'traffic-report-test', [
            '2026-12-07|books.show' => 12,
            '2026-12-07|home' => 8,
            'dimension:["2026-12-07","source","direct"]' => 10,
            'dimension:["2026-12-07","source","search"]' => 7,
            'dimension:["2026-12-07","source","referral"]' => 3,
            'dimension:["2026-12-07","referrer","google.de"]' => 7,
            'dimension:["2026-12-07","referrer","other"]' => 3,
            'dimension:["2026-12-06","referrer","example.org"]' => 50,
            'route-dimension:["2026-12-07","books.show","source","search"]' => 4,
            'route-dimension:["2026-12-07","books.show","source","direct"]' => 8,
            'route-dimension:["2026-12-07","home","source","search"]' => 3,
            'route-dimension:["2026-12-07","books.show","referrer","google.de"]' => 4,
            'route-dimension:["2026-12-07","home","referrer","google.de"]' => 3,
        ]);

        $this->get('/glance/traffic/source?period=day&group=catalog&value=search&lang=en')
            ->assertOk()
            ->assertViewHas('report', fn (array $report): bool => $report['total'] === 12
                && $report['ranked'] === ['direct' => 8, 'search' => 4]
                && $report['days'] === ['2026-12-07' => 4]
                && $report['topRoutes'] === ['books.show' => 4])
            ->assertViewHas('unit', 'day')
            ->assertSee('33.3')
            ->assertSee('name="value" value="search"', escape: false);

        $this->get('/glance/traffic/referrer?period=day&lang=en')
            ->assertOk()
            ->assertViewHas('report', fn (array $report): bool => $report['total'] === 10
                && $report['distinct'] === 1 && $report['days'] === ['2026-12-07' => 10])
            ->assertSee('google.de')
            ->assertSee('70.0')
            ->assertSee('Other domains')
            ->assertDontSee('example.org');

        config(['glance.page_view_dimensions' => ['referrer']]);
        $this->get('/glance/traffic/source')->assertNotFound();
    }

    public function test_pending_reports_have_own_pages_and_keep_the_filters(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'database.default' => 'testing',
            'glance.events' => ['sample.event'],
            'glance.route_groups' => ['catalog' => ['books.*']],
            'glance.custom_page_view_dimensions' => ['theme' => ['label' => 'Reading theme', 'values' => []]],
        ]);
        $this->withoutMiddleware([Authenticate::class, Authorize::class]);
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));

        foreach (['browser', 'os', 'device', 'language', 'locale', 'theme'] as $report) {
            $this->get('/glance/traffic/'.$report.'?period=day&group=catalog&lang=de')
                ->assertOk()
                ->assertViewIs('glance::coming-soon')
                ->assertSee('Demnächst')
                ->assertSee('action="'.url('/glance/traffic/'.$report).'"', escape: false)
                ->assertSee('name="group" value="catalog"', escape: false);
        }

        $this->get('/glance/events?lang=en')
            ->assertOk()
            ->assertViewIs('glance::coming-soon')
            ->assertSee('Coming soon');
        $this->get('/glance/traffic/unknown')->assertNotFound();

        config(['glance.events' => [], 'glance.page_view_dimensions' => ['source']]);
        $this->get('/glance/events')->assertNotFound();
        $this->get('/glance/traffic/browser')->assertNotFound();
    }
}
