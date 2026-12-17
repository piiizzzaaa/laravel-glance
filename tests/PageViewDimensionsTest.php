<?php

namespace Piiizzzaaa\Glance\Tests;

use Illuminate\Http\Request;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\GlanceServiceProvider;
use Piiizzzaaa\Glance\PageViews\DimensionTotals;
use Piiizzzaaa\Glance\PageViews\PageViewDimensions;

final class PageViewDimensionsTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    public function test_built_in_dimensions_are_coarse_and_referrer_urls_and_campaign_values_are_discarded(): void
    {
        $this->app->setLocale('fr_CA');
        $request = Request::create('https://example.test/record/123?utm_source=private-tag', 'GET', [], [], [], [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/130.0.0.0 Mobile Safari/537.36 EdgA/130.0',
            'HTTP_REFERER' => 'https://www.google.de/search?q=private-query#result',
            'HTTP_ACCEPT_LANGUAGE' => 'en-US;q=0.5,de-DE;q=0.9',
        ]);
        $metrics = $this->app->make(PageViewDimensions::class);

        $this->assertSame([
            'browser' => 'Edge',
            'os' => 'Android',
            'device' => 'mobile',
            'referrer' => 'google.de',
            'source' => 'campaign',
            'language' => 'de',
            'locale' => 'fr',
        ], $metrics->server($request));
        $untagged = Request::create('https://example.test/', 'GET', [], [], [], [
            'HTTP_REFERER' => 'https://www.google.de/search?q=private-query',
        ]);
        $this->assertSame('search', $metrics->server($untagged)['source']);
        $internal = Request::create('https://example.test/', 'GET', [], [], [], [
            'HTTP_REFERER' => 'https://www.example.test/private-path?private-query',
        ]);
        $this->assertSame('internal', $metrics->server($internal)['source']);
        $this->assertArrayNotHasKey('referrer', $metrics->server($internal));
    }

    public function test_custom_dimensions_accept_only_configured_values_from_the_selected_source(): void
    {
        config([
            'glance.page_view_dimensions' => [],
            'glance.custom_page_view_dimensions' => [
                'theme' => ['label' => 'Theme', 'values' => ['dark' => 'Dark', 'light' => 'Light'], 'client' => true],
                'edition' => ['label' => 'Edition', 'values' => ['public' => 'Public']],
                'source' => ['label' => 'Override', 'values' => ['custom' => 'Custom']],
            ],
        ]);
        $values = ['theme' => 'dark', 'edition' => 'public', 'source' => 'custom', 'unconfigured' => 'value'];
        $request = Request::create('/');
        $request->attributes->set('glance.dimensions', $values);
        $metrics = $this->app->make(PageViewDimensions::class);

        $this->assertSame(['edition' => 'public'], $metrics->server($request));
        $this->assertSame(['theme' => 'dark'], $metrics->custom($values, client: true));
        $this->assertSame([], $metrics->custom(['theme' => 'free-text'], client: true));
    }

    public function test_doi_attribution_preserves_the_referring_domain_and_requires_a_doi_signal(): void
    {
        config(['glance.page_view_dimensions' => ['source', 'referrer']]);
        $metrics = $this->app->make(PageViewDimensions::class);

        foreach ([
            ['', 'https://doi.org/10.58016/example', ['referrer' => 'doi.org', 'source' => 'doi']],
            ['', 'https://dx.doi.org/', ['referrer' => 'dx.doi.org', 'source' => 'doi']],
            ['?utm_source=DOI', 'https://journal.example/article', ['referrer' => 'journal.example', 'source' => 'doi']],
            ['?utm_source=doi', '', ['source' => 'doi']],
            ['?utm_source=newsletter', 'https://doi.org/', ['referrer' => 'doi.org', 'source' => 'campaign']],
            ['', 'https://doi.org.example/', ['referrer' => 'doi.org.example', 'source' => 'referral']],
            ['', 'https://journal.example/doi/10.58016/example', ['referrer' => 'journal.example', 'source' => 'referral']],
            ['', '', ['source' => 'direct']],
        ] as [$query, $referrer, $expected]) {
            $request = Request::create('https://example.test/record/123'.$query, server: ['HTTP_REFERER' => $referrer]);

            $this->assertSame($expected, $metrics->server($request));
        }
    }

    public function test_mixed_page_view_batches_are_retryable_and_the_report_filters_its_date_range(): void
    {
        config(['database.default' => 'testing']);
        $this->artisan('migrate')->assertSuccessful();
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));
        $today = now()->toImmutable();
        $store = app(CounterStore::class);
        $counts = [
            '2026-12-07|home' => 3,
            'dimension:["2026-12-07","browser","Safari"]' => 2,
            'dimension:["2026-12-07","browser","Firefox"]' => 1,
            'dimension:["2026-12-07","theme","dark"]' => 2,
            'dimension:["2026-11-30","theme","light"]' => 5,
            'route-dimension:["2026-12-07","home","browser","Safari"]' => 2,
            'route-dimension:["2026-12-07","search.index","browser","Firefox"]' => 1,
            'route-dimension:["2026-12-07","home","theme","dark"]' => 2,
            'route-dimension:["2026-11-30","home","theme","light"]' => 5,
        ];
        $id = '8c7d940f-7687-4098-8dcb-012e3a9c394a';
        $store->store(CounterBuffer::PAGE_VIEWS, $id, $counts);
        $store->store(CounterBuffer::PAGE_VIEWS, $id, $counts);

        $this->assertSame([
            'browser' => ['Safari' => 2, 'Firefox' => 1],
            'theme' => ['dark' => 2],
            'referrer' => [],
        ], app(DimensionTotals::class)->between($today->subDays(6), $today, ['browser', 'theme', 'referrer']));

        $this->assertSame([
            'browser' => ['Safari' => 2],
            'theme' => ['dark' => 2],
        ], app(DimensionTotals::class)->between($today->subDays(6), $today, ['browser', 'theme'], ['home']));
    }
}
