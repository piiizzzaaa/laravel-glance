<?php

namespace Piiizzzaaa\Glance\Tests;

use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Orchestra\Testbench\TestCase;
use PDOException;
use Piiizzzaaa\Glance\GlanceServiceProvider;

final class WorkerRecoveryTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    public function test_a_failed_sqlite_commit_can_be_retried_on_a_fresh_connection(): void
    {
        $database = tempnam(sys_get_temp_dir(), 'glance-sqlite-');
        config([
            'database.default' => 'glance-test',
            'database.connections.glance-test' => [
                'driver' => 'sqlite',
                'database' => $database,
                'foreign_key_constraints' => true,
            ],
        ]);

        try {
            $this->artisan('migrate')->assertSuccessful();
            DB::statement('CREATE TABLE parent (id INTEGER PRIMARY KEY)');
            DB::statement('CREATE TABLE child (parent_id INTEGER REFERENCES parent(id) DEFERRABLE INITIALLY DEFERRED)');
            DB::unprepared('CREATE TRIGGER check_glance_batch AFTER INSERT ON glance_page_view_batches
                BEGIN INSERT INTO child VALUES (1); END');

            $batch = ['batch_id', 'test-batch', 'claimed_at', now()->timestamp, now()->toDateString().'|home', '3'];
            $redis = Mockery::mock(Connection::class);
            $redis->shouldReceive('eval')->once()->withArgs(fn (string $script) => str_contains($script, 'HGETALL'))->andReturn($batch);
            $redis->shouldReceive('setex')->once();
            Redis::shouldReceive('connection')->andReturn($redis);
            $failedConnection = DB::connection();

            try {
                Artisan::call('glance:work');
                $this->fail('The deferred constraint should fail at commit.');
            } catch (PDOException $exception) {
                $this->assertStringContainsString('FOREIGN KEY constraint failed', $exception->getMessage());
            }

            $this->assertNotSame($failedConnection, DB::connection());
            $this->assertSame(0, DB::table('glance_page_view_batches')->count());
            DB::table('parent')->insert(['id' => 1]);

            $redis->shouldReceive('eval')->once()->withArgs(fn (string $script) => str_contains($script, 'HGETALL'))->andReturn($batch);
            $redis->shouldReceive('eval')->once()->withArgs(fn (string $script) => str_contains($script, 'DEL'))->andReturn(1);
            $redis->shouldReceive('eval')->once()->withArgs(fn (string $script) => str_contains($script, 'HGETALL'))->andReturn([]);
            $redis->shouldReceive('setex')->once();

            $this->assertSame(0, Artisan::call('glance:work'));
            $this->assertSame(1, DB::table('glance_page_view_batches')->count());
            $this->assertSame(3, (int) DB::table('glance_page_views')->sum('views'));
        } finally {
            DB::purge();
            unlink($database);
        }
    }
}
