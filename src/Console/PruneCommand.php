<?php

namespace Piiizzzaaa\Glance\Console;

use Illuminate\Console\Command;
use Piiizzzaaa\Glance\Counters\Retention;
use Piiizzzaaa\Glance\GlanceDatabase;

final class PruneCommand extends Command
{
    protected $signature = 'glance:prune {--dry-run : Count expired records}';

    protected $description = 'Delete expired Glance analytics and batch receipts';

    public function handle(Retention $retention): int
    {
        $dryRun = $this->option('dry-run');
        $rows = [];

        foreach ($retention->expired() as $table => $query) {
            $rows[] = [$table, $dryRun ? $query->count() : $query->delete()];
        }

        if (! $dryRun && GlanceDatabase::schema()->hasTable('glance_health')) {
            GlanceDatabase::connection()->table('glance_health')->upsert([[
                'name' => 'prune',
                'completed_at' => now()->timestamp,
                'deleted_rows' => array_sum(array_column($rows, 1)),
            ]], ['name']);
        }

        $this->table(['Table', $dryRun ? 'Expired' : 'Deleted'], $rows);

        return self::SUCCESS;
    }
}
