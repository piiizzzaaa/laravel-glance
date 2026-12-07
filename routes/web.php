<?php

use Illuminate\Support\Facades\Route;
use Piiizzzaaa\Glance\Http\PreviewController;

Route::prefix(config('glance.path', 'glance'))
    ->middleware(['web', 'auth', 'can:viewGlance'])
    ->group(function (): void {
        Route::get('/', PreviewController::class)->name('glance.preview');
        Route::get('/assets/glance.png', [PreviewController::class, 'logo'])->name('glance.logo');
    });
