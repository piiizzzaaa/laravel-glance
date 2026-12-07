<?php

namespace Piiizzzaaa\Glance\Tests;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\GlanceServiceProvider;
use Piiizzzaaa\Glance\PageViews\PageViewTargets;

final class PageViewTargetsTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    public function test_a_public_id_uses_the_concrete_path_and_keeps_the_original_value_after_binding(): void
    {
        config(['glance.page_view_target_parameters' => ['viewer' => ['id']]]);
        $route = Route::get('/view/{id}', fn () => 'OK')->name('viewer');
        $request = Request::create('/view/retro_123?search=private-value');
        $route->bind($request);
        $route->setParameter('id', (object) ['id' => 'retro_123']);

        $this->assertSame('/view/retro_123', app(PageViewTargets::class)->path($request, $route));
    }

    public function test_a_concrete_path_requires_every_present_parameter_to_be_allowed_and_safe(): void
    {
        config(['glance.page_view_target_parameters' => ['viewer' => ['id']]]);
        $targets = app(PageViewTargets::class);
        $route = Route::get('/view/{id}/{secret?}', fn () => 'OK')->name('viewer');
        $hidden = Request::create('/view/retro_123/private-token');
        $unsafe = Request::create('/view/name%40example.org');
        $public = Request::create('/view/retro_123');
        $default = Route::get('/account/{id}', fn () => 'OK')->name('account');

        $this->assertNull($targets->path($hidden, $route->bind($hidden)));
        $this->assertNull($targets->path($unsafe, $route->bind($unsafe)));
        $this->assertSame('/view/retro_123', $targets->path($public, $route->bind($public)));
        $this->assertNull($targets->path($public, $default->bind(Request::create('/account/123'))));
    }

    public function test_paths_can_be_searched_and_share_the_page_view_batch_receipt(): void
    {
        config(['database.default' => 'testing']);
        $this->artisan('migrate')->assertSuccessful();
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));
        $today = now()->toImmutable();
        $id = '217cf8bc-a82a-41f0-81d4-d7ce86ac2a43';
        $counts = [
            '2026-12-07|viewer' => 3,
            'target:["2026-12-07","viewer","/view/retro_123"]' => 2,
            'target:["2026-12-07","viewer","/view/retro-123"]' => 1,
            'target:["2026-12-07","excluded.viewer","/private/retro_123"]' => 6,
            'target:["2026-11-30","viewer","/view/retro_123"]' => 9,
        ];
        $store = app(CounterStore::class);
        $store->store(CounterBuffer::PAGE_VIEWS, $id, $counts);
        $store->store(CounterBuffer::PAGE_VIEWS, $id, $counts);

        $this->assertSame(
            [['route' => 'viewer', 'path' => '/view/retro_123', 'views' => 2]],
            app(PageViewTargets::class)->between($today->subDays(6), $today, 'retro_123', ['viewer']),
        );
    }
}
