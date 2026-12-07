<?php

namespace Piiizzzaaa\Glance;

use Illuminate\Support\ServiceProvider;
use Piiizzzaaa\Glance\Console\InstallCommand;
use Piiizzzaaa\Glance\Console\WorkCommand;
use Piiizzzaaa\Glance\Events\AnalyticsEvent;
use Piiizzzaaa\Glance\Events\CountAnalyticsEvent;
use Piiizzzaaa\Glance\Http\RecordPageView;

final class GlanceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/glance.php', 'glance');
        $this->app->singleton(Glance::class);
    }

    public function boot(): void
    {
        $this->app['router']->aliasMiddleware('glance.pageview', RecordPageView::class);
        $this->app['events']->listen(AnalyticsEvent::class, CountAnalyticsEvent::class);
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'glance');

        if ($this->app['config']->get('glance.preview_enabled')) {
            $this->loadViewsFrom(__DIR__.'/../resources/views', 'glance');
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/glance.php' => $this->app->configPath('glance.php'),
            ], 'glance-config');

            $this->commands([InstallCommand::class, WorkCommand::class]);
        }
    }
}
