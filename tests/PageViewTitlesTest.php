<?php

namespace Piiizzzaaa\Glance\Tests;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\GlanceServiceProvider;
use Piiizzzaaa\Glance\PageViews\PageViewTitles;
use Symfony\Component\HttpFoundation\Response;

final class PageViewTitlesTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    public function test_it_extracts_the_server_rendered_title_as_plain_text(): void
    {
        app()->setLocale('de_DE');
        $route = Route::get('/home', fn () => 'OK')->name('home');
        $request = Request::create('/home');
        $response = new Response(<<<'HTML'
            <!doctype html><html><head>
            <!-- <title>Comment</title> -->
            <script>const text = '<title>Script</title>';</script>
            <title> Bücher&nbsp;&amp;
              Bilder </title>
            </head><body><svg><title>Icon</title></svg></body></html>
            HTML);

        $this->assertSame(
            ['title' => 'Bücher & Bilder', 'locale' => 'de-de', 'observedAt' => 1000],
            app(PageViewTitles::class)->capture($request, $response, $route, null, 1000),
        );
    }

    public function test_query_dependent_or_unapproved_pages_require_a_safe_tracking_target(): void
    {
        $titles = app(PageViewTitles::class);
        $route = Route::get('/view/{id}', fn () => 'OK')->name('viewer.show');
        $request = Request::create('/view/123?q=personal-value');
        $response = new Response('<head><title>personal-value</title></head>');

        $this->assertNull($titles->capture($request, $response, $route, '/view/123', 1000));

        $request->attributes->set('glance.page_title', 'Public document');
        $this->assertNull($titles->capture($request, $response, $route, null, 1000));
        $this->assertSame('Public document', $titles->capture($request, $response, $route, '/view/123', 1000)['title']);

        config(['glance.page_view_title_exclude_routes' => ['viewer.*']]);
        $this->assertNull($titles->capture($request, $response, $route, '/view/123', 1000));
    }

    public function test_titles_stay_separate_by_path_and_locale_across_replayed_or_delayed_batches(): void
    {
        config(['database.default' => 'testing', 'app.fallback_locale' => 'en']);
        $this->artisan('migrate')->assertSuccessful();
        $store = app(CounterStore::class);
        $titles = app(PageViewTitles::class);
        $store->store(CounterBuffer::PAGE_VIEWS, 'latest', [
            'title:["viewer","/view/A","de"]' => '[2000,"Handschrift"]',
            'title:["viewer","/view/A","en"]' => '[1500,"Manuscript"]',
            'title:["viewer","/view/a","de"]' => '[2100,"Zeichnung"]',
        ]);
        $store->store(CounterBuffer::PAGE_VIEWS, 'delayed', [
            'title:["viewer","/view/A","de"]' => '[1000,"Voriger Titel"]',
        ]);
        $store->store(CounterBuffer::PAGE_VIEWS, 'latest', [
            'title:["viewer","/view/A","de"]' => '[3000,"Wiederholter Batch"]',
        ]);

        $this->assertSame(['viewer' => ['/view/A' => 'Handschrift']], $titles->forPaths(['viewer'], ['/view/A'], 'de'));
        $this->assertSame(['viewer' => ['/view/A' => 'Manuscript']], $titles->forPaths(['viewer'], ['/view/A'], 'fr'));
        $this->assertSame(['viewer' => ['/view/a' => 'Zeichnung']], $titles->forPaths(['viewer'], ['/view/a'], 'en'));
    }
}
