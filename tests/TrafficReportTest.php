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

    public function test_the_doi_source_shows_referring_domains_and_distinguishes_unavailable_history(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'database.default' => 'testing',
            'glance.route_groups' => ['catalog' => ['books.*']],
        ]);
        $this->withoutMiddleware([Authenticate::class, Authorize::class]);
        $this->artisan('migrate')->assertSuccessful();
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(12, 0));
        app(CounterStore::class)->store(CounterBuffer::PAGE_VIEWS, 'doi-referrer-report', [
            '2026-12-14|books.show' => 10,
            '2026-12-14|home' => 9,
            'dimension:["2026-12-14","source","doi"]' => 19,
            'dimension:["2026-12-14","doi_referrer","catalog.example"]' => 4,
            'dimension:["2026-12-14","doi_referrer","journal.example"]' => 2,
            'dimension:["2026-12-14","doi_referrer","unknown"]' => 2,
            'dimension:["2026-12-14","doi_referrer","other"]' => 1,
            'route-dimension:["2026-12-14","books.show","source","doi"]' => 10,
            'route-dimension:["2026-12-14","books.show","doi_referrer","catalog.example"]' => 4,
            'route-dimension:["2026-12-14","books.show","doi_referrer","unknown"]' => 2,
            'route-dimension:["2026-12-14","books.show","doi_referrer","other"]' => 1,
            'route-dimension:["2026-12-14","home","source","doi"]' => 9,
            'route-dimension:["2026-12-14","home","doi_referrer","journal.example"]' => 2,
        ]);

        $this->get('/glance/traffic/source?value=doi&period=day&group=catalog&lang=de')
            ->assertOk()
            ->assertViewHas('doiReferrers', ['total' => 10, 'domains' => ['catalog.example' => 4, 'unknown' => 2, 'other' => 1]])
            ->assertSee('Herkunft der DOI-Aufrufe')
            ->assertSee('catalog.example')
            ->assertSee('Herkunft unbekannt')
            ->assertSee('Herkunftserfassung nicht verfügbar')
            ->assertSee('20,0')
            ->assertSee('30,0')
            ->assertDontSee('journal.example');

        $this->get('/glance/traffic/source?value=doi&period=day&lang=en')
            ->assertOk()
            ->assertSee('journal.example');

        $this->get('/glance/traffic/source?period=day&lang=en')
            ->assertOk()
            ->assertSee('#doi-referrers')
            ->assertDontSee('Where DOI visits came from');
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

    public function test_the_browser_report_ranks_families_and_filters_the_trend_and_top_pages(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'database.default' => 'testing',
            'glance.route_groups' => ['catalog' => ['books.*']],
        ]);
        $this->withoutMiddleware([Authenticate::class, Authorize::class]);
        $this->artisan('migrate')->assertSuccessful();
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(12, 0));
        app(CounterStore::class)->store(CounterBuffer::PAGE_VIEWS, 'browser-report-test', [
            '2026-12-07|books.show' => 6,
            '2026-12-14|books.index' => 10,
            '2026-12-14|home' => 20,
            'dimension:["2026-12-07","browser","Safari"]' => 6,
            'dimension:["2026-12-14","browser","Safari"]' => 4,
            'dimension:["2026-12-14","browser","Chrome"]' => 23,
            'dimension:["2026-12-14","browser","bot"]' => 2,
            'dimension:["2026-12-14","browser","unknown"]' => 1,
            'route-dimension:["2026-12-07","books.show","browser","Safari"]' => 6,
            'route-dimension:["2026-12-14","books.index","browser","Safari"]' => 4,
            'route-dimension:["2026-12-14","books.index","browser","Chrome"]' => 3,
            'route-dimension:["2026-12-14","books.index","browser","bot"]' => 2,
            'route-dimension:["2026-12-14","books.index","browser","unknown"]' => 1,
            'route-dimension:["2026-12-14","home","browser","Chrome"]' => 20,
        ]);

        $this->get('/glance/traffic/browser?period=month&group=catalog&value=Safari&lang=de')
            ->assertOk()
            ->assertViewIs('glance::traffic')
            ->assertViewHas('report', fn (array $report): bool => $report['total'] === 16
                && $report['ranked'] === ['Safari' => 10, 'Chrome' => 3, 'bot' => 2, 'unknown' => 1]
                && $report['days'] === ['2026-12-07' => 6, '2026-12-14' => 4]
                && $report['topRoutes'] === ['books.show' => 6, 'books.index' => 4])
            ->assertViewHas('unit', 'week')
            ->assertViewHas('series', fn (array $series): bool => array_column($series, 'value') === [0, 0, 0, 0, 6, 4])
            ->assertSee('Browsernutzung im Zeitverlauf')
            ->assertSee('Browserfamilien')
            ->assertSee('Unbekannt')
            ->assertSee('100,0')
            ->assertSee('conic-gradient(#008eb7 0% 100%)')
            ->assertSee('name="value" value="Safari,Chrome"', escape: false)
            ->assertSee('Alle Browser anzeigen')
            ->assertSee('name="value" value="Safari"', escape: false)
            ->assertSee('name="group" value="catalog"', escape: false);

        $this->get('/glance/traffic/browser?period=month&group=catalog&value=Safari,Chrome,Safari&lang=en')
            ->assertOk()
            ->assertViewHas('selectedValues', ['Safari', 'Chrome'])
            ->assertViewHas('report', fn (array $report): bool => $report['days'] === ['2026-12-07' => 6, '2026-12-14' => 7]
                && $report['topRoutes'] === ['books.index' => 7, 'books.show' => 6])
            ->assertSee('<dd>13', escape: false)
            ->assertSee('76.9')
            ->assertSee('23.1')
            ->assertDontSee('12.5')
            ->assertSee('name="value" value="Safari,Chrome"', escape: false)
            ->assertSee('name="value" value="Chrome"', escape: false)
            ->assertSee('name="value" value="Safari"', escape: false);

        $this->get('/glance/traffic/browser?period=day&lang=en')
            ->assertOk()
            ->assertViewHas('report', fn (array $report): bool => $report['total'] === 30
                && $report['ranked']['Chrome'] === 23
                && $report['days'] === ['2026-12-14' => 30])
            ->assertSee('Browser usage over time')
            ->assertSee('conic-gradient(')
            ->assertDontSee('Show all browsers');

        $this->get('/glance/traffic/browser?period=day&date=2026-12-13&lang=en')
            ->assertOk()
            ->assertSee('No browser data for this selection yet.');
    }

    public function test_os_device_and_browser_language_reports_share_the_pie_and_multiple_selection(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'database.default' => 'testing',
            'glance.route_groups' => ['catalog' => ['books.*']],
        ]);
        $this->withoutMiddleware([Authenticate::class, Authorize::class]);
        $this->artisan('migrate')->assertSuccessful();
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(12, 0));
        app(CounterStore::class)->store(CounterBuffer::PAGE_VIEWS, 'os-device-report-test', [
            '2026-12-14|books.show' => 10,
            '2026-12-14|books.index' => 2,
            '2026-12-14|home' => 20,
            'route-dimension:["2026-12-14","books.show","os","Windows"]' => 6,
            'route-dimension:["2026-12-14","books.show","os","Android"]' => 4,
            'route-dimension:["2026-12-14","books.index","os","iOS"]' => 2,
            'route-dimension:["2026-12-14","home","os","Windows"]' => 20,
            'route-dimension:["2026-12-14","books.show","device","desktop"]' => 6,
            'route-dimension:["2026-12-14","books.show","device","mobile"]' => 4,
            'route-dimension:["2026-12-14","books.index","device","tablet"]' => 2,
            'route-dimension:["2026-12-14","home","device","desktop"]' => 20,
            'route-dimension:["2026-12-14","books.show","language","de"]' => 6,
            'route-dimension:["2026-12-14","books.show","language","fr"]' => 4,
            'route-dimension:["2026-12-14","books.index","language","unknown"]' => 2,
            'route-dimension:["2026-12-14","home","language","de"]' => 20,
        ]);

        foreach ([
            'os' => ['Windows', 'Android', 'iOS', 'Betriebssysteme', 'Betriebssysteme'],
            'device' => ['desktop', 'mobile', 'tablet', 'Gerätetypen', 'Gerätetypen'],
            'language' => ['de', 'fr', 'unknown', 'Browsersprachen', 'Sprachen'],
        ] as $dimension => [$first, $second, $third, $heading, $resetLabel]) {
            $path = '/glance/traffic/'.$dimension.'?period=day&group=catalog&lang=de';
            $response = $this->get($path.'&value='.$first.','.$second)
                ->assertOk()
                ->assertViewIs('glance::traffic')
                ->assertViewHas('selectedValues', [$first, $second])
                ->assertViewHas('report', fn (array $report): bool => $report['ranked'] === [$first => 6, $second => 4, $third => 2]
                    && $report['days'] === ['2026-12-14' => 10]
                    && $report['topRoutes'] === ['books.show' => 10])
                ->assertSee($heading.' im Zeitverlauf')
                ->assertSee('Alle '.$resetLabel.' anzeigen')
                ->assertSee('<dd>10', escape: false)
                ->assertSee('conic-gradient(#008eb7 0% 60%, #e59400 60% 100%)')
                ->assertSee('name="value" value="'.$first.','.$second.'"', escape: false)
                ->assertSee('name="group" value="catalog"', escape: false);

            if ($dimension === 'language') {
                $response->assertDontSee('class="traffic-category-icon"', escape: false);
            } else {
                $response->assertSee('class="traffic-category-icon"', escape: false);
            }

            $this->get($path)->assertOk()->assertSee('<dd>12', escape: false);
        }

        $this->get('/glance/traffic/language?period=day&group=catalog&value=de,fr&lang=en')
            ->assertOk()
            ->assertSee(extension_loaded('intl') ? 'French (fr)' : 'fr')
            ->assertSee('Unknown')
            ->assertSee('Preferred browser languages');
    }

    public function test_app_language_and_custom_dimensions_have_filters_and_a_period_comparison(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'database.default' => 'testing',
            'glance.route_groups' => ['catalog' => ['books.*']],
            'glance.custom_page_view_dimensions' => [
                'theme' => [
                    'label' => 'glance::dashboard.theme',
                    'values' => ['dark' => 'glance::dashboard.dark', 'light,high' => 'Light high contrast', 'light' => 'glance::dashboard.light'],
                    'client' => true,
                ],
                'edition' => ['label' => 'Edition', 'values' => ['public' => 'Public']],
            ],
        ]);
        $this->withoutMiddleware([Authenticate::class, Authorize::class]);
        $this->artisan('migrate')->assertSuccessful();
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));
        app(CounterStore::class)->store(CounterBuffer::PAGE_VIEWS, 'app-dimension-report-test', [
            '2026-12-05|books.show' => 6,
            '2026-12-07|books.show' => 12,
            '2026-12-07|home' => 20,
            'route-dimension:["2026-12-05","books.show","theme","dark"]' => 4,
            'route-dimension:["2026-12-05","books.show","theme","light,high"]' => 2,
            'route-dimension:["2026-12-07","books.show","theme","dark"]' => 6,
            'route-dimension:["2026-12-07","books.show","theme","light,high"]' => 3,
            'route-dimension:["2026-12-07","books.show","theme","light"]' => 3,
            'route-dimension:["2026-12-07","home","theme","dark"]' => 20,
            'route-dimension:["2026-12-05","books.show","locale","de"]' => 4,
            'route-dimension:["2026-12-05","books.show","locale","fr"]' => 2,
            'route-dimension:["2026-12-07","books.show","locale","de"]' => 9,
            'route-dimension:["2026-12-07","books.show","locale","fr"]' => 3,
            'route-dimension:["2026-12-07","home","locale","en"]' => 20,
        ]);

        $filters = '?period=day&group=catalog&compare_from=2026-12-05&compare_to=2026-12-05&lang=de';
        $this->get('/glance/traffic/locale'.$filters.'&value=de,fr')
            ->assertOk()
            ->assertViewIs('glance::traffic')
            ->assertViewHas('selectedValues', ['de', 'fr'])
            ->assertViewHas('previousTraffic', fn (array $previous): bool => $previous['selected'] === 6)
            ->assertSee('App-Sprachen im Zeitverlauf')
            ->assertSee(extension_loaded('intl') ? 'Französisch (fr)' : 'fr')
            ->assertSee("+100\u{00a0}%");

        $this->get('/glance/traffic/theme'.$filters.'&value='.rawurlencode('["dark","light,high"]'))
            ->assertOk()
            ->assertViewIs('glance::traffic')
            ->assertViewHas('selectedValues', ['dark', 'light,high'])
            ->assertViewHas('report', fn (array $report): bool => $report['days'] === ['2026-12-07' => 9]
                && $report['topRoutes'] === ['books.show' => 9])
            ->assertViewHas('previousTraffic', fn (array $previous): bool => $previous['selected'] === 6
                && $previous['routes'] === ['books.show' => 6])
            ->assertSee('Farbschema im Zeitverlauf')
            ->assertSee('Light high contrast')
            ->assertSee('Dunkel')
            ->assertSee("+50\u{00a0}%")
            ->assertSee('conic-gradient(')
            ->assertSee('action="/glance/traffic/theme#traffic-ranking"', escape: false)
            ->assertSee('name="group" value="catalog"', escape: false)
            ->assertSee('name="compare_from" value="2026-12-05"', escape: false);

        $this->get('/glance/traffic/edition'.$filters)->assertOk()->assertSee('Edition im Zeitverlauf');
        $this->get('/glance/traffic/unknown')->assertNotFound();

        config(['glance.page_view_dimensions' => ['source']]);
        $this->get('/glance/traffic/browser')->assertNotFound();
        $this->get('/glance/traffic/os')->assertNotFound();
        $this->get('/glance/traffic/device')->assertNotFound();
        $this->get('/glance/traffic/language')->assertNotFound();
        $this->get('/glance/traffic/locale')->assertNotFound();
        $this->get('/glance/traffic/theme')->assertOk();
    }
}
