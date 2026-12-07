<?php

namespace Piiizzzaaa\Glance\Tests;

use Illuminate\Support\Facades\Event;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\Events\AnalyticsEvent;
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
}
