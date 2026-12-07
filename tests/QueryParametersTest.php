<?php

namespace Piiizzzaaa\Glance\Tests;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\GlanceServiceProvider;
use Piiizzzaaa\Glance\PageViews\PageViewQueryParameters;

final class QueryParametersTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    public function test_only_configured_bounded_values_on_safe_paths_are_recorded(): void
    {
        $route = Route::get('/view/{id}', fn () => 'OK')->name('viewer.show');
        $collector = app(PageViewQueryParameters::class);
        $request = Request::create('/view/doc?p=2&sort=recent&q=private&cache=false');
        $this->assertSame([], $collector->capture($request, $route, '/view/doc'));

        config(['glance.page_view_query_parameters' => [
            'viewer.show' => ['p' => ['min' => 1, 'max' => 2000], 'sort' => ['values' => ['recent']]],
        ]]);
        $this->assertSame(['p' => '2', 'sort' => 'recent'], $collector->capture($request, $route, '/view/doc'));
        $this->assertSame([], $collector->capture($request, $route, null));

        foreach (['p[]=2', 'p=2001', 'p=00', 'p=2e1', 'p=0', 'sort=name'] as $query) {
            $this->assertSame([], $collector->capture(Request::create('/view/doc?'.$query), $route, '/view/doc'));
        }
    }

    public function test_query_values_are_separate_from_page_totals_and_filter_by_allowed_route_and_path(): void
    {
        config([
            'database.default' => 'testing',
            'glance.page_view_query_parameters' => ['viewer' => ['p' => ['min' => 1, 'max' => 3]]],
        ]);
        $this->artisan('migrate')->assertSuccessful();
        $today = now()->toImmutable()->toDateString();
        $counts = [
            "$today|viewer" => 6,
            'query:'.json_encode([$today, 'viewer', '/view/A', 'p', '1']) => 2,
            'query:'.json_encode([$today, 'viewer', '/view/a', 'p', '2']) => 3,
            'query:'.json_encode([$today, 'viewer', '/view/A', 'old', '2']) => 1,
        ];
        $store = app(CounterStore::class);
        $store->store(CounterBuffer::PAGE_VIEWS, 'f58c431b-3e9a-4aeb-ae55-c7d711eaa51b', $counts, now()->timestamp);
        $store->store(CounterBuffer::PAGE_VIEWS, 'f58c431b-3e9a-4aeb-ae55-c7d711eaa51b', $counts, now()->timestamp);

        $values = app(PageViewQueryParameters::class);
        $date = now()->toImmutable();
        $this->assertSame(['2', '1'], array_column($values->between($date, $date, 'view/a', ['viewer']), 'value'));
        $this->assertSame([], $values->between($date, $date, 'view/a', ['disabled']));
        $this->assertDatabaseHas('glance_page_views', ['route' => 'viewer', 'views' => 6]);
    }
}
