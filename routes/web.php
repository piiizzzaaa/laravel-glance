<?php

use Illuminate\Support\Facades\Route;
use Piiizzzaaa\Glance\Http\EventsController;
use Piiizzzaaa\Glance\Http\GeographyController;
use Piiizzzaaa\Glance\Http\HealthController;
use Piiizzzaaa\Glance\Http\PageViewsController;
use Piiizzzaaa\Glance\Http\PreviewController;
use Piiizzzaaa\Glance\Http\RoutesController;
use Piiizzzaaa\Glance\Http\TrafficController;

Route::prefix(config('glance.path', 'glance'))
    ->middleware(['web', 'auth', 'can:viewGlance'])
    ->group(function (): void {
        Route::get('/', PreviewController::class)->name('glance.preview');
        Route::get('/routes', RoutesController::class)->name('glance.routes');
        Route::get('/health', HealthController::class)->name('glance.health');
        Route::get('/page-views', PageViewsController::class)->name('glance.page-views');
        Route::get('/traffic/geography', GeographyController::class)->name('glance.geography');
        Route::get('/traffic/source', TrafficController::class)->defaults('dimension', 'source')->name('glance.traffic.source');
        Route::get('/traffic/referrer', TrafficController::class)->defaults('dimension', 'referrer')->name('glance.traffic.referrer');
        foreach (TrafficController::PIE_DIMENSIONS as $dimension) {
            Route::get('/traffic/'.$dimension, TrafficController::class)
                ->defaults('dimension', $dimension)->name('glance.traffic.'.$dimension);
        }
        Route::get('/traffic/{dimension}', TrafficController::class)->name('glance.traffic.dimension');
        Route::get('/events', EventsController::class)->name('glance.events');
        Route::get('/live', [PreviewController::class, 'livePage'])->name('glance.live.page');
        Route::get('/live/data', [PreviewController::class, 'live'])->name('glance.live');
        Route::get('/assets/live.js', [PreviewController::class, 'liveScript'])->name('glance.live.script');
        Route::get('/assets/{asset}', [PreviewController::class, 'dashboardAsset'])
            ->whereIn('asset', [
                'dashboard.css', 'dashboard.js',
                'glance_light.png', 'glance_dark.png',
                'glance_light_horizontal.png', 'glance_dark_horizontal.png',
            ])->name('glance.dashboard.asset');
        Route::get('/assets/glance.png', [PreviewController::class, 'logo'])->name('glance.logo');
    });
