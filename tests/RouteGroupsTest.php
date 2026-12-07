<?php

namespace Piiizzzaaa\Glance\Tests;

use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\GlanceServiceProvider;
use Piiizzzaaa\Glance\PageViews\RouteGroups;

final class RouteGroupsTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    public function test_host_routes_do_not_create_groups_for_missing_packages(): void
    {
        Route::get('/status', fn () => 'OK')->name('pulse');
        Route::get('/back-office', fn () => 'OK')->name('filament.admin.pages.dashboard');
        Route::get('/api/status', fn () => 'OK')->name('platform.status');
        Route::getRoutes()->refreshNameLookups();
        config([
            'glance.route_groups' => ['home' => ['home']],
            'glance.route_group_labels' => ['home' => 'glance::dashboard.home'],
        ]);
        $groups = $this->app->make(RouteGroups::class);

        $this->assertSame(['home' => ['home'], 'api' => ['api', 'api.*', 'platform.status']], $groups->patterns());
        $this->assertSame(['home' => 'glance::dashboard.home', 'api' => 'glance::dashboard.api'], $groups->labels($groups->patterns()));
    }
}
