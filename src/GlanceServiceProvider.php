<?php

namespace Piiizzzaaa\Glance;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Support\ServiceProvider;
use Piiizzzaaa\Glance\Console\CopySqliteCommand;
use Piiizzzaaa\Glance\Console\InstallCommand;
use Piiizzzaaa\Glance\Console\MigrateCommand;
use Piiizzzaaa\Glance\Console\PruneCommand;
use Piiizzzaaa\Glance\Console\RoutesCommand;
use Piiizzzaaa\Glance\Console\WorkCommand;
use Piiizzzaaa\Glance\Events\AnalyticsEvent;
use Piiizzzaaa\Glance\Events\CountAnalyticsEvent;
use Piiizzzaaa\Glance\Http\RecordPageView;
use Piiizzzaaa\Glance\PageViews\PageViewDimensions;
use Piiizzzaaa\Glance\PageViews\PageViewPolicy;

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
        $this->callAfterResolving(HttpKernel::class, function (HttpKernel $kernel): void {
            if (! $kernel instanceof Kernel) {
                return;
            }

            if (array_key_exists('web', $kernel->getMiddlewareGroups())) {
                $kernel->appendMiddlewareToGroup('web', RecordPageView::class.':'.PageViewPolicy::AUTOMATIC);
            }

            if ($this->app->make(PageViewPolicy::class)->hasIncludeRules()) {
                $kernel->pushMiddleware(RecordPageView::class.':'.PageViewPolicy::CONFIGURED);
            }
        });
        $this->app['events']->listen(AnalyticsEvent::class, CountAnalyticsEvent::class);
        if (in_array(GlanceDatabase::connectionName(), [null, config('database.default')], true)) {
            $this->loadMigrationsFrom(GlanceDatabase::migrationsPath());
        }
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'glance');

        if ($this->app->make(PageViewDimensions::class)->hasClientDimensions()) {
            $this->loadRoutesFrom(__DIR__.'/../routes/signals.php');
        }

        if ($this->app['config']->get('glance.preview_enabled')) {
            $this->loadViewsFrom(__DIR__.'/../resources/views', 'glance');
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/glance.php' => $this->app->configPath('glance.php'),
            ], 'glance-config');

            $this->commands([
                InstallCommand::class, MigrateCommand::class, CopySqliteCommand::class,
                WorkCommand::class, RoutesCommand::class, PruneCommand::class,
            ]);
        }
    }
}
