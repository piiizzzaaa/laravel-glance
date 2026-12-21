<?php

namespace Piiizzzaaa\Glance\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;
use Piiizzzaaa\Glance\Counters\Retention;
use RuntimeException;
use Throwable;

final class CopySqliteCommand extends Command
{
    protected $signature = 'glance:copy-sqlite {--from= : Source Laravel connection} {--to= : Target Laravel connection}';

    protected $description = 'Copy existing Glance statistics to an initialized, empty SQLite database';

    public function handle(): int
    {
        $from = $this->option('from');
        $to = $this->option('to');
        $configured = config('database.connections', []);
        if (! isset($configured[$from], $configured[$to]) || $from === $to) {
            $this->error('Specify two distinct configured connections with --from and --to.');

            return self::FAILURE;
        }

        try {
            $source = DB::connection($from);
            $target = DB::connection($to);
            foreach ([$source, $target] as $connection) {
                if ($connection->getDriverName() !== 'sqlite' || $connection->getTablePrefix() !== '') {
                    throw new RuntimeException('Both connections must use SQLite without a table prefix.');
                }
            }

            $input = $this->databasePath($source->getPdo());
            $pdo = $target->getPdo();
            $output = $this->databasePath($pdo);
            $inputFile = stat($input);
            $outputFile = stat($output);
            if ($input === $output || ($inputFile['dev'] === $outputFile['dev'] && $inputFile['ino'] === $outputFile['ino'])) {
                throw new RuntimeException('The connections point to the same SQLite file.');
            }

            $uri = 'file:'.str_replace('%2F', '/', rawurlencode($input)).'?mode=ro';
            $pdo->prepare('ATTACH DATABASE ? AS glance_source')->execute([$uri]);
            try {
                $rows = $target->transaction(fn (): array => $this->copyTables($pdo));
            } finally {
                // Discard this command's attachment even if copying throws.
                DB::purge($to);
            }
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(['Table', 'Copied rows'], $rows);

        return self::SUCCESS;
    }

    private function databasePath(PDO $pdo): string
    {
        foreach ($pdo->query('PRAGMA database_list')->fetchAll(PDO::FETCH_ASSOC) as $database) {
            if ($database['name'] === 'main' && $database['file'] !== '') {
                return $database['file'];
            }
        }

        throw new RuntimeException('Both connections must point to on-disk SQLite databases.');
    }

    /** @return list<array{string, int}> */
    private function copyTables(PDO $pdo): array
    {
        $rows = [];
        foreach (Retention::tables() as $table) {
            $columns = $this->columns($pdo, 'main', $table);
            $sourceColumns = $this->columns($pdo, 'glance_source', $table);
            if ($columns === [] || array_diff($columns, $sourceColumns) !== [] || array_diff($sourceColumns, $columns) !== []) {
                throw new RuntimeException("Glance schemas differ for {$table}. Run the Glance migrations on both databases first.");
            }
            if ((int) $pdo->query("SELECT EXISTS(SELECT 1 FROM main.{$table})")->fetchColumn() !== 0) {
                throw new RuntimeException("Target table {$table} already contains data.");
            }

            $list = implode(', ', array_map(static fn (string $column): string => '"'.str_replace('"', '""', $column).'"', $columns));
            $count = (int) $pdo->query("SELECT COUNT(*) FROM glance_source.{$table}")->fetchColumn();
            $pdo->exec("INSERT INTO main.{$table} ({$list}) SELECT {$list} FROM glance_source.{$table}");
            if ((int) $pdo->query("SELECT COUNT(*) FROM main.{$table}")->fetchColumn() !== $count) {
                throw new RuntimeException("Copied row count differs for {$table}.");
            }
            $rows[] = [$table, $count];
        }

        return $rows;
    }

    /** @return list<string> */
    private function columns(PDO $pdo, string $schema, string $table): array
    {
        return array_column($pdo->query("PRAGMA {$schema}.table_info({$table})")->fetchAll(PDO::FETCH_ASSOC), 'name');
    }
}
