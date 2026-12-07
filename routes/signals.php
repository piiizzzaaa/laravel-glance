<?php

use Illuminate\Support\Facades\Route;
use Piiizzzaaa\Glance\Http\RecordPageViewSignals;

Route::prefix(config('glance.path', 'glance'))
    ->middleware('web')
    ->post('/signals', RecordPageViewSignals::class)
    ->name('glance.signals');
