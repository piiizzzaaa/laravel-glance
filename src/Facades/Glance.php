<?php

namespace Piiizzzaaa\Glance\Facades;

use Illuminate\Support\Facades\Facade;
use Piiizzzaaa\Glance\Glance as GlanceService;

/**
 * @method static void record(string $name, array $properties = [])
 *
 * @see GlanceService
 */
final class Glance extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return GlanceService::class;
    }
}
