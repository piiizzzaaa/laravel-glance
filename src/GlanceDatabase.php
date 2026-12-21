<?php

namespace Piiizzzaaa\Glance;

use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\DB;

final class GlanceDatabase
{
    public static function connectionName(): ?string
    {
        return config('glance.db_connection') ?: null;
    }

    public static function connection(): Connection
    {
        return DB::connection(self::connectionName());
    }

    public static function schema(): Builder
    {
        return self::connection()->getSchemaBuilder();
    }

    public static function migrationsPath(): string
    {
        return dirname(__DIR__).'/database/migrations';
    }
}
