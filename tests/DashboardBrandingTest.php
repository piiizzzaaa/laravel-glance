<?php

namespace Piiizzzaaa\Glance\Tests;

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\Authorize;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\GlanceServiceProvider;

final class DashboardBrandingTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('glance.preview_enabled', true);
    }

    public function test_the_dashboard_resolves_logo_overrides_independently_for_each_theme(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'database.default' => 'testing',
            'glance.logo' => ['light' => 'branding/portal-light.svg'],
        ]);
        $this->withoutMiddleware([Authenticate::class, Authorize::class]);

        $this->get('/glance')
            ->assertOk()
            ->assertSee('--brand-custom-light: url("http://localhost/branding/portal-light.svg")')
            ->assertDontSee('--brand-custom-dark');

        config(['glance.logo' => [
            'light' => ' ',
            'dark' => 'https://cdn.example.test/portal-dark.svg?v=2&theme=dark',
        ]]);

        $this->get('/glance')
            ->assertOk()
            ->assertDontSee('--brand-custom-light')
            ->assertSee('--brand-custom-dark: url("https://cdn.example.test/portal-dark.svg?v=2&theme=dark")');
    }
}
