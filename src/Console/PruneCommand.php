<?php

namespace Piiizzzaaa\Glance\Console;

use Illuminate\Console\Command;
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

        $this->table(['Table', $dryRun ? 'Expired' : 'Deleted'], $rows);

        return self::SUCCESS;
    }
}
