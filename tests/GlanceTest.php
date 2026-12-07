<?php

namespace Piiizzzaaa\Glance\Tests;

use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\Events\AnalyticsEvent;
use Piiizzzaaa\Glance\Events\EventMeasurements;
use Piiizzzaaa\Glance\Facades\Glance;
use Piiizzzaaa\Glance\GlanceServiceProvider;

final class GlanceTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    public function test_recording_is_disabled_by_default(): void
    {
        Event::fake([AnalyticsEvent::class]);

        $this->assertFalse(config('glance.enabled'));

        Glance::record('download');

        Event::assertNotDispatched(AnalyticsEvent::class);
    }

    public function test_the_facade_dispatches_an_analytics_event_when_enabled(): void
    {
        config(['glance.enabled' => true]);
        Event::fake([AnalyticsEvent::class]);

        Glance::record('download', ['format' => 'pdf']);

        Event::assertDispatched(
            AnalyticsEvent::class,
            fn (AnalyticsEvent $event): bool => $event->name === 'download'
                && $event->properties === ['format' => 'pdf'],
        );
    }

    public function test_only_configured_event_names_are_buffered_without_properties(): void
    {
        config([
            'glance.enabled' => true,
            'glance.events' => ['pdf.download_started' => 'PDF downloads started'],
        ]);
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('hincrby')
            ->once()
            ->with('{glance:events}:pending', '2026-12-07|pdf.download_started', 1);
        Redis::shouldReceive('connection')->once()->with('default')->andReturn($connection);

        Glance::record('pdf.download_started', ['format' => 'pdf']);
        Glance::record('unconfigured');
        config(['glance.enabled' => false]);
        Glance::record('pdf.download_started');
    }

    public function test_an_event_batch_can_be_replayed_without_double_counting(): void
    {
        config(['database.default' => 'testing']);
        $this->artisan('migrate')->assertSuccessful();
        $store = app(CounterStore::class);
        $id = '217cf8bc-a82a-41f0-81d4-d7ce86ac2a43';
        $counts = [now()->toDateString().'|pdf.download_started' => 2];

        $store->store(CounterBuffer::EVENTS, $id, $counts);
        $store->store(CounterBuffer::EVENTS, $id, $counts);

        $this->assertSame(
            ['pdf.download_started' => 2, 'missing' => 0],
            $store->eventsToday(['pdf.download_started', 'missing']),
        );
    }

    public function test_an_event_and_its_configured_measurements_are_buffered_together(): void
    {
        config([
            'glance.enabled' => true,
            'glance.events' => ['pdf.download_started' => 'PDF downloads started'],
            'glance.event_measurements' => ['pdf.download_started' => [
                'file_size_bytes' => ['max' => 100],
                'generation_ms' => ['max' => 1000],
                'too_large' => ['max' => 100],
            ]],
        ]);
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('eval')->once()->with(
            Mockery::type('string'),
            1,
            '{glance:events}:pending',
            '2026-12-07|pdf.download_started',
            'measurement:["2026-12-07","pdf.download_started","file_size_bytes",36]',
            'measurement:["2026-12-07","pdf.download_started","generation_ms",0]',
        );
        Redis::shouldReceive('connection')->once()->with('default')->andReturn($connection);

        Glance::record('pdf.download_started', [
            'file_size_bytes' => 33, 'generation_ms' => 0, 'too_large' => 101, 'document_id' => 42,
        ]);
    }

    public function test_event_percentiles_use_ordered_daily_buckets_and_skip_replayed_batches(): void
    {
        config(['database.default' => 'testing']);
        $this->artisan('migrate')->assertSuccessful();
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(12, 0));
        $store = app(CounterStore::class);
        $id = '217cf8bc-a82a-41f0-81d4-d7ce86ac2a43';
        $counts = [
            '2026-12-07|pdf.download_started' => 20,
            'measurement:["2026-12-07","pdf.download_started","generation_ms",4000]' => 2,
            'measurement:["2026-12-07","pdf.download_started","generation_ms",1000]' => 10,
            'measurement:["2026-12-07","pdf.download_started","generation_ms",2000]' => 8,
            'measurement:["2026-12-06","pdf.download_started","generation_ms",1]' => 50,
        ];
        $store->store(CounterBuffer::EVENTS, $id, $counts);
        $store->store(CounterBuffer::EVENTS, $id, $counts);

        $stats = app(EventMeasurements::class)->today([
            'pdf.download_started' => [
                'generation_ms' => ['label' => 'PDF time', 'unit' => 's', 'divisor' => 1000, 'max' => 9000],
                'file_size_bytes' => ['label' => 'PDF size', 'unit' => 'MiB', 'divisor' => 1048576, 'max' => 9000],
            ],
        ]);
        $this->assertSame([20, 0], array_column($stats, 'samples'));
        $this->assertSame([1000, null], array_column($stats, 'median'));
        $this->assertSame([4000, null], array_column($stats, 'p95'));
        $this->assertSame(20, $store->eventsToday(['pdf.download_started'])['pdf.download_started']);
    }
}
