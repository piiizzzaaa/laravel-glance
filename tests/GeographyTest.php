<?php

namespace Piiizzzaaa\Glance\Tests;

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Http\Request;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\GlanceServiceProvider;
use Piiizzzaaa\Glance\PageViews\Geography;
use Piiizzzaaa\Glance\PageViews\PageViewDimensions;

final class GeographyTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('glance.preview_enabled', true);
    }

    public function test_geographic_reports_share_country_and_region_filters_with_period_comparisons(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'database.default' => 'testing',
            'glance.geoip_database' => '/missing/GeoLite2-Country.mmdb',
            'glance.route_groups' => ['catalog' => ['books.*']],
        ]);
        $this->withoutMiddleware([Authenticate::class, Authorize::class]);
        $this->artisan('migrate')->assertSuccessful();
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(12, 0));
        $counts = [];
        foreach ([
            ['2026-12-13', 'books.show', 'DE', 3],
            ['2026-12-13', 'books.show', 'FR', 2],
            ['2026-12-14', 'books.show', 'DE', 8],
            ['2026-12-14', 'books.show', 'FR', 2],
            ['2026-12-14', 'books.show', 'US', 4],
            ['2026-12-14', 'books.show', 'unknown', 1],
            ['2026-12-14', 'home', 'DE', 7],
        ] as [$day, $route, $country, $views]) {
            $fields = [
                "$day|$route",
                'dimension:'.json_encode([$day, Geography::DIMENSION, $country]),
                'route-dimension:'.json_encode([$day, $route, Geography::DIMENSION, $country]),
            ];
            foreach ($fields as $field) {
                $counts[$field] = ($counts[$field] ?? 0) + $views;
            }
        }
        app(CounterStore::class)->store(CounterBuffer::PAGE_VIEWS, 'geography-test', $counts);

        $this->get('/glance/traffic/geography?period=day&group=catalog&geo=europe&lang=de')
            ->assertOk()
            ->assertViewHas('ranked', ['DE' => 8, 'FR' => 2])
            ->assertViewHas('total', 10)
            ->assertViewHas('previousTotal', 5)
            ->assertSee('Deutschland')
            ->assertSee('Seitenaufrufe nach Land')
            ->assertSee('geo-level-5')
            ->assertSee('geo=europe');

        $this->get('/glance/page-views?period=day&group=catalog&geo=DE')
            ->assertOk()
            ->assertViewHas('total', 8)
            ->assertViewHas('previousTotal', 3)
            ->assertViewHas('unit', 'day')
            ->assertViewHas('hasHourlyProfile', false)
            ->assertViewHas('topRoutes', fn (array $routes): bool => $routes[0]['value'] === 8);

        $this->get('/glance/traffic/geography?period=day&group=catalog')
            ->assertOk()
            ->assertViewHas('total', 15)
            ->assertViewHas('knownCountries', 3);

        $this->get('/glance/page-views?period=day&group=catalog&geo%5B%5D=DE')
            ->assertOk()
            ->assertViewHas('total', 15);
    }

    public function test_unavailable_geolocation_does_not_replace_other_dimensions(): void
    {
        $request = Request::create('/', server: ['REMOTE_ADDR' => '81.2.69.160']);
        $dimensions = app(PageViewDimensions::class);
        $this->assertArrayNotHasKey(Geography::DIMENSION, $dimensions->server($request));

        config(['glance.geoip_database' => '/missing/GeoLite2-Country.mmdb']);
        $recorded = $dimensions->server($request);
        $this->assertSame('unknown', $recorded[Geography::DIMENSION]);
        $this->assertSame('direct', $recorded['source']);
        $this->assertNotContains('81.2.69.160', $recorded);
    }
}
