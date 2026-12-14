<?php

namespace Piiizzzaaa\Glance\Tests;

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\Authorize;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\GlanceServiceProvider;

final class EventReportTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('glance.preview_enabled', true);
    }

    public function test_legacy_and_structured_events_keep_their_counts_and_can_be_filtered(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'database.default' => 'testing',
            'glance.events' => [
                'pdf.download_started' => 'PDF downloads',
                'search.no_results' => ['label' => 'Empty searches', 'group' => 'research'],
                'citation.copied' => ['label' => 'Copied citations', 'type' => 'citation', 'group' => 'research'],
            ],
            'glance.event_types' => ['citation' => 'Citation'],
            'glance.event_groups' => [
                'exports' => ['label' => 'Exports', 'events' => ['pdf.*', 'search.*']],
                'research' => 'Research',
            ],
            'glance.event_measurements' => ['pdf.download_started' => [
                'size' => ['label' => 'PDF size', 'unit' => 'B', 'divisor' => 1, 'max' => 1000],
            ]],
        ]);
        $this->withoutMiddleware([Authenticate::class, Authorize::class]);
        $this->artisan('migrate')->assertSuccessful();
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(12, 0));
        app(CounterStore::class)->store(CounterBuffer::EVENTS, 'event-report-test', [
            '2026-12-14|pdf.download_started' => 7,
            '2026-12-14|search.no_results' => 3,
            '2026-12-13|search.no_results' => 20,
            '2026-12-14|citation.copied' => 2,
            'measurement:["2026-12-14","pdf.download_started","size",100]' => 2,
        ]);

        $this->get('/glance/events?period=day&lang=en')
            ->assertOk()
            ->assertViewHas('total', 12)
            ->assertViewHas('groupBars', fn (array $bars): bool => array_column($bars, 'value') === [7, 5])
            ->assertSee('PDF downloads')
            ->assertSee('Download')
            ->assertSee('Copied citations');

        $this->get('/glance/events?period=day&event_group=research&event_type=citation')
            ->assertOk()
            ->assertViewHas('total', 2)
            ->assertViewHas('eventFilters', ['event_group' => 'research', 'event_type' => 'citation'])
            ->assertSee('name="event_group" value="research"', escape: false)
            ->assertDontSee('Empty searches')
            ->assertDontSee('PDF downloads');

        $this->get('/glance/events?period=day&event=pdf.download_started')
            ->assertOk()
            ->assertViewHas('total', 7)
            ->assertSee('PDF size')
            ->assertSee('100.00 B');

        $this->get('/glance?period=day')->assertOk()->assertSee('Copied citations');
        config(['glance.events' => []]);
        $this->get('/glance/events')->assertNotFound();
    }
}
