<?php

namespace Piiizzzaaa\Glance;

use Illuminate\Support\ServiceProvider;
use Piiizzzaaa\Glance\Console\InstallCommand;

final class GlanceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/glance.php', 'glance');
        $this->app->singleton(Glance::class);
    }

    public function boot(): void
    {
        if ($this->app['config']->get('glance.preview_enabled')) {
            $this->loadViewsFrom(__DIR__.'/../resources/views', 'glance');
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/glance.php' => $this->app->configPath('glance.php'),
            ], 'glance-config');

            $this->commands([InstallCommand::class]);
        }
    }
}
