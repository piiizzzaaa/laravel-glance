<?php

namespace Piiizzzaaa\Glance\Tests;

use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\GlanceServiceProvider;

final class RetentionTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    public function test_pruning_keeps_the_boundary_day_and_expires_titles_and_receipts(): void
    {
        config(['database.default' => 'testing', 'glance.retention_days' => 2]);
        $this->artisan('migrate')->assertSuccessful();
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));
        $store = app(CounterStore::class);
        $old = now()->subDays(100);
        $this->travelTo($old);
        $store->store(CounterBuffer::PAGE_VIEWS, 'old', [
            '2026-12-05|archive' => 8,
            'title:["archive","","en"]' => json_encode([now()->getTimestampMs(), 'Archive']),
        ]);
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));
        $store->store(CounterBuffer::PAGE_VIEWS, 'recent', [
            '2026-12-06|archive' => 2,
            '2026-12-05|discard' => 1,
        ], now()->timestamp);

        $this->artisan('glance:prune --dry-run')->assertSuccessful();
        $this->assertDatabaseMissing('glance_health', ['name' => 'prune']);
        $this->assertDatabaseHas('glance_page_view_batches', ['id' => 'old']);
        $this->assertDatabaseHas('glance_page_views', ['day' => '2026-12-05', 'route' => 'archive']);
        $this->assertDatabaseMissing('glance_page_views', ['route' => 'discard']);
        $this->artisan('glance:prune')->assertSuccessful();
        $this->assertDatabaseHas('glance_health', ['name' => 'prune', 'completed_at' => now()->timestamp, 'deleted_rows' => 3]);
        $this->assertDatabaseMissing('glance_page_view_batches', ['id' => 'old']);
        $this->assertDatabaseMissing('glance_page_titles', ['title' => 'Archive']);
        $this->assertDatabaseMissing('glance_page_views', ['day' => '2026-12-05']);
        $this->assertDatabaseHas('glance_page_views', ['day' => '2026-12-06', 'views' => 2]);

        $store->store(CounterBuffer::PAGE_VIEWS, 'old', ['2026-12-06|archive' => 8], $old->timestamp);
        $this->assertDatabaseHas('glance_page_views', ['day' => '2026-12-06', 'views' => 2]);
    }
}
