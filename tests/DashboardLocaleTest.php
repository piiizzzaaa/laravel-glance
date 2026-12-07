<?php

namespace Piiizzzaaa\Glance\Tests;

use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\GlanceServiceProvider;
use Piiizzzaaa\Glance\Http\DashboardLocale;

final class DashboardLocaleTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    public function test_launch_languages_cover_the_same_dashboard_keys(): void
    {
        $languages = [
            'en' => 'Page views today',
            'de' => 'Seitenaufrufe heute',
            'es' => 'Vistas de página de hoy',
            'fr' => 'Pages vues aujourd’hui',
        ];
        $keys = array_keys(require __DIR__.'/../lang/en/dashboard.php');

        foreach ($languages as $code => $heading) {
            $translations = require __DIR__.'/../lang/'.$code.'/dashboard.php';
            $this->assertSame($keys, array_keys($translations));

            $this->app->setLocale($code);
            $locale = $this->app->make(DashboardLocale::class);
            $this->assertSame($heading, $locale->text('page_views_today'));
            $this->assertSame($code, $locale->code());
        }
    }

    public function test_dashboard_labels_follow_laravel_locale_with_english_as_package_fallback(): void
    {
        $this->app->setLocale('de');
        $locale = $this->app->make(DashboardLocale::class);
        $this->assertSame('Suche', $locale->label('glance::dashboard.search'));
        $this->assertSame('1.234,50', $locale->number(1234.5, 2));
        $this->assertStringContainsString('Dez', $locale->date('2026-12-07'));
        $this->assertSame('Custom group', $locale->label('Custom group'));

        $this->app->setLocale('it');
        $this->app['translator']->setFallback('it');

        $this->assertSame('Page views today', $locale->text('page_views_today'));
    }
}
