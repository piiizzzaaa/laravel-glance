<?php

namespace Piiizzzaaa\Glance\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Piiizzzaaa\Glance\Counters\Retention;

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

        if (! $dryRun && Schema::hasTable('glance_health')) {
            DB::table('glance_health')->upsert([[
                'name' => 'prune',
                'completed_at' => now()->timestamp,
                'deleted_rows' => array_sum(array_column($rows, 1)),
            ]], ['name']);
        }

        $this->table(['Table', $dryRun ? 'Expired' : 'Deleted'], $rows);

        return self::SUCCESS;
    }
}
