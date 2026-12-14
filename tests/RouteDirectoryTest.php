<?php

namespace Piiizzzaaa\Glance\Tests;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\GlanceServiceProvider;
use Piiizzzaaa\Glance\Http\RoutesController;
use Piiizzzaaa\Glance\PageViews\RouteDirectory;

final class RouteDirectoryTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('glance.preview_enabled', true);
    }

    public function test_tree_keeps_routes_that_share_a_path_and_preserves_route_parameters(): void
    {
        Route::get('/archive', fn () => 'OK')->middleware('glance.pageview')->name('archive.index');
        Route::domain('second.example')->get('/archive', fn () => 'OK')->middleware('glance.pageview')->name('archive.second');
        Route::post('/archive', fn () => 'OK')->middleware('glance.pageview')->name('archive.store');
        Route::get('/archive/{item}/download', fn () => 'OK')->middleware('glance.pageview')->name('archive.download');
        Route::get('/archive/unnamed', fn () => 'OK')->middleware('glance.pageview')->name('generated::test');
        $directory = $this->app->make(RouteDirectory::class);
        $entries = $directory->search($directory->entries(['archive.index' => 3, 'archive.download' => 2], ['archive' => ['archive.*']]), '/ARCHIVE');
        $tree = $directory->tree($entries);
        $archive = $tree['children']['archive'];

        $this->assertSame(['archive.index', 'archive.second'], array_column($archive['entries'], 'name'));
        $this->assertSame([3, 0], array_column($archive['entries'], 'views'));
        $download = $archive['children']['{item}']['children']['download']['entries'][0];
        $this->assertSame('archive.download', $download['name']);
        $this->assertSame('archive', $download['group']);
        $this->assertSame(2, $download['views']);
        $this->assertArrayNotHasKey('unnamed', $archive['children']);
    }

    public function test_the_directory_hides_excluded_routes_even_with_existing_views(): void
    {
        config([
            'glance.enabled' => false,
            'glance.page_view_exclude_paths' => ['/private/*'],
            'glance.page_view_exclude_groups' => ['restricted'],
            'glance.route_groups' => ['restricted' => ['archive.restricted']],
        ]);
        $this->app->make(Kernel::class);
        Route::middleware('web')->group(function (): void {
            Route::get('/cms', fn () => 'OK')->name('cms.index');
            Route::get('/archive', fn () => 'OK')->name('archive.index');
        });
        Route::get('/private/draft', fn () => 'OK')->middleware('glance.pageview')->name('draft');
        Route::get('/archive/restricted', fn () => 'OK')->middleware('glance.pageview')->name('archive.restricted');
        $directory = $this->app->make(RouteDirectory::class);
        $entries = $directory->entries(['cms.index' => 5, 'draft' => 4, 'archive.restricted' => 3], config('glance.route_groups'));

        $this->assertSame(['archive.index'], array_column($entries, 'name'));
        $this->assertSame([0], array_column($entries, 'views'));
        $this->assertSame(['archive'], array_keys($directory->tree($entries)['children']));
    }

    public function test_tree_shows_concrete_paths_under_their_template_and_can_find_paths_beyond_the_row_limit(): void
    {
        config([
            'database.default' => 'testing',
            'glance.page_view_target_parameters' => ['viewer' => ['retro_id'], 'album' => ['id']],
            'glance.route_groups' => ['viewer' => ['viewer'], 'album' => ['album']],
        ]);
        Route::get('/view/{retro_id}', fn () => 'OK')->middleware('glance.pageview')->name('viewer');
        Route::get('/album/{id}', fn () => 'OK')->middleware('glance.pageview')->name('album');
        Route::getRoutes()->refreshNameLookups();
        $this->artisan('migrate')->assertSuccessful();
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));

        $counts = [
            '2026-12-07|viewer' => 45,
            'target:["2026-12-07","viewer","/view/retro_42323"]' => 20,
            'target:["2026-12-07","viewer","/view/retro_52322"]' => 12,
            'target:["2026-12-06","viewer","/view/retro_42323"]' => 100,
            '2026-12-07|album' => 1251,
            'target:["2026-12-07","album","/album/rare"]' => 1,
            'performance:["2026-12-07","viewer",""]:response_us' => 30000,
            'performance:["2026-12-07","viewer",""]:timed' => 2,
            'performance:["2026-12-07","viewer",""]:html_bytes' => 24576,
            'performance:["2026-12-07","viewer",""]:sized' => 1,
            'performance:["2026-12-07","viewer","/view/retro_42323"]:response_us' => 20000,
            'performance:["2026-12-07","viewer","/view/retro_42323"]:timed' => 1,
            'performance:["2026-12-06","viewer",""]:response_us' => 30000,
            'performance:["2026-12-06","viewer",""]:timed' => 3,
            'performance:["2026-12-06","viewer",""]:html_bytes' => 65536,
            'performance:["2026-12-06","viewer",""]:sized' => 2,
            'performance:["2026-12-06","viewer","/view/retro_42323"]:response_us' => 120000,
            'performance:["2026-12-06","viewer","/view/retro_42323"]:timed' => 1,
            'performance:["2026-12-06","viewer","/view/retro_42323"]:html_bytes' => 4096,
            'performance:["2026-12-06","viewer","/view/retro_42323"]:sized' => 1,
            'performance:["2026-12-05","viewer",""]:response_us' => 48000,
            'performance:["2026-12-05","viewer",""]:timed' => 2,
            'performance:["2026-12-05","viewer",""]:html_bytes' => 12288,
            'performance:["2026-12-05","viewer",""]:sized' => 1,
        ];
        for ($path = 1; $path <= 25; $path++) {
            $counts['target:["2026-12-07","album","/album/'.$path.'"]'] = 50;
        }
        app(CounterStore::class)->store(CounterBuffer::PAGE_VIEWS, 'route-tree-test', $counts);

        $render = fn (string $query) => $this->app->call(app(RoutesController::class), [
            'request' => Request::create('/glance/routes?period=day&'.$query),
        ]);
        $view = $render('lang=en');
        $data = $view->getData();
        $this->assertSame(45, $data['entries'][1]['views']);
        $this->assertSame([20, 12], array_column($data['treeTargets']['viewer']['paths'], 'views'));
        $this->assertEquals(['response_ms' => 15.0, 'html_bytes' => 24576.0], $data['performance']['viewer']['']);
        $this->assertEquals(['response_ms' => 20.0, 'html_bytes' => null], $data['performance']['viewer']['/view/retro_42323']);
        $this->assertArrayNotHasKey('/view/retro_52322', $data['performance']['viewer']);
        $this->assertEquals(['response_ms' => 10.0, 'html_bytes' => 32768.0], $data['previousPerformance']['viewer']['']);
        $html = $view->render();
        $this->assertStringContainsString('24.0 KiB', $html);
        $this->assertStringContainsString("+50\u{00a0}% · Up from 10.0 ms", $html);
        $this->assertStringContainsString("−25\u{00a0}% · Down from 32.0 KiB", $html);
        $this->assertStringContainsString("−83.3\u{00a0}% · Down from 120.0 ms", $html);
        $this->assertStringNotContainsString('from 4.0 KiB', $html);
        $this->assertStringContainsString('metric-trend--down metric-trend--lower-better', $html);
        $this->assertStringContainsString('metric-trend--up metric-trend--lower-better', $html);
        $this->assertStringContainsString('Comparison period', $html);
        $this->assertTrue($data['hasComparablePerformance']);
        $this->assertStringNotContainsString('no matching performance measurements', $html);
        $this->assertCount(25, $data['treeTargets']['album']['paths']);
        $this->assertTrue($data['treeTargets']['album']['hasMore']);
        $this->assertMatchesRegularExpression('~<summary[^>]*>\s*<span[^>]*>\s*<code>/view/\{retro_id\}</code>.*?</summary>\s*<ul[^>]*>.*?/view/retro_42323.*?/view/retro_52322~s', $view->render());

        $search = $render('q=rare')->getData();
        $this->assertSame(['album'], array_column($search['entries'], 'name'));
        $this->assertSame(['/album/rare'], array_column($search['treeTargets']['album']['paths'], 'path'));
        $this->assertSame([], $render('q=rare&group=viewer')->getData()['entries']);
        $this->assertSame([20, 12], array_column($render('q=%2Fview%2F%7Bretro_id%7D')->getData()['treeTargets']['viewer']['paths'], 'views'));
        $custom = $render('q=view&group=viewer&compare_from=2026-12-05&compare_to=2026-12-05&lang=en');
        $this->assertEquals(['response_ms' => 24.0, 'html_bytes' => 12288.0], $custom->getData()['previousPerformance']['viewer']['']);
        $this->assertStringContainsString("+100\u{00a0}% · Up from 12.0 KiB", $custom->render());
        $noComparison = $render('q=view&compare_from=2026-12-04&compare_to=2026-12-04&lang=en');
        $this->assertFalse($noComparison->getData()['hasComparablePerformance']);
        $this->assertStringContainsString('no matching performance measurements', $noComparison->render());

        $legacyLink = $render('view=list&q=rare')->render();
        $this->assertStringContainsString('class="route-tree-panel"', $legacyLink);
        $this->assertStringContainsString('/album/rare', $legacyLink);
        $this->assertStringNotContainsString('name="view"', $legacyLink);
        $this->assertStringContainsString('No concrete paths recorded for this selection yet.', $render('date=2026-12-05&lang=en')->render());
    }
}
