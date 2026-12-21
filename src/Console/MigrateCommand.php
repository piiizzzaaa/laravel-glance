<?php

namespace Piiizzzaaa\Glance\Console;

use Illuminate\Console\Command;
use Piiizzzaaa\Glance\GlanceDatabase;

final class MigrateCommand extends Command
{
    protected $signature = 'glance:migrate {--database= : Laravel connection to initialize} {--force}';

    protected $description = 'Run only Glance migrations on the specified database connection';

    public function handle(): int
    {
        $database = $this->option('database') ?: GlanceDatabase::connectionName();
        if ($database === null || ! array_key_exists($database, config('database.connections', []))) {
            $this->error('Specify a configured database connection using --database or GLANCE_DB_CONNECTION.');

            return self::FAILURE;
        }

        return $this->call('migrate', [
            '--database' => $database,
            '--path' => [GlanceDatabase::migrationsPath()],
            '--realpath' => true,
            '--force' => $this->option('force'),
        ]);
    }
}
