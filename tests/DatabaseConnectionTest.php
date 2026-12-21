<?php

namespace Piiizzzaaa\Glance\Tests;

use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\GlanceServiceProvider;
use Piiizzzaaa\Glance\PageViews\DimensionTotals;

final class DatabaseConnectionTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    public function test_sqlite_copy_preserves_history_and_glance_switches_reads_writes_and_pruning(): void
    {
        $source = tempnam(sys_get_temp_dir(), 'glance-source-');
        $target = tempnam(sys_get_temp_dir(), 'glance-target-');
        unlink($target);

        config([
            'database.default' => 'source',
            'database.connections.source' => ['driver' => 'sqlite', 'database' => $source],
            'database.connections.target' => ['driver' => 'sqlite', 'database' => $target],
            'glance.retention_days' => 3,
        ]);
        $today = now()->toImmutable()->startOfDay();
        $day = $today->toDateString();
        $expired = $today->subDays(6)->toDateString();

        try {
            $this->artisan('migrate')->assertSuccessful();
            $sourceDb = DB::connection('source');
            $sourceDb->statement('CREATE TABLE app_records (value INTEGER)');
            $sourceDb->table('app_records')->insert(['value' => 42]);
            $store = app(CounterStore::class);
            $store->store(CounterBuffer::PAGE_VIEWS, 'already-processed', [
                "$day|home" => 5,
                "$expired|home" => 7,
                'dimension:'.json_encode([$day, 'source', 'doi'], JSON_THROW_ON_ERROR) => 5,
            ]);

            $this->artisan('glance:migrate', ['--database' => 'target', '--force' => true])->assertSuccessful();
            $this->assertFileExists($target);
            $this->assertFalse(DB::connection('target')->getSchemaBuilder()->hasTable('app_records'));
            $this->assertSame('source', DB::getDefaultConnection());
            $options = ['--from' => 'source', '--to' => 'target'];
            DB::connection('target')->table('glance_health')->insert(['name' => 'prune', 'completed_at' => now()->timestamp, 'deleted_rows' => 0]);
            $this->artisan('glance:copy-sqlite', $options)->assertFailed();
            $this->assertSame(0, DB::connection('target')->table('glance_page_views')->count());
            DB::connection('target')->table('glance_health')->delete();
            $this->artisan('glance:copy-sqlite', $options)->assertSuccessful();
            $this->artisan('glance:copy-sqlite', $options)->assertFailed();

            config(['glance.db_connection' => 'target']);
            $store->store(CounterBuffer::PAGE_VIEWS, 'already-processed', ["$day|home" => 5]);
            $store->store(CounterBuffer::PAGE_VIEWS, 'new-batch', ["$day|home" => 2]);
            $report = app(DimensionTotals::class)->trafficReport($today, $today, 'source', null, 'doi');
            $this->assertSame(5, $report['total']);

            $this->artisan('glance:prune')->assertSuccessful();
            $targetDb = DB::connection('target');
            $this->assertSame(7, (int) $targetDb->table('glance_page_views')->sum('views'));
            $this->assertSame(1, (int) $targetDb->table('glance_health')->value('deleted_rows'));
            $this->assertSame(12, (int) $sourceDb->table('glance_page_views')->sum('views'));
            $this->assertSame(42, (int) $sourceDb->table('app_records')->value('value'));
        } finally {
            DB::purge('source');
            DB::purge('target');
            unlink($source);
            if (is_file($target)) {
                unlink($target);
            }
        }
    }
}
