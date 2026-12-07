<?php

namespace Piiizzzaaa\Glance\Events;

use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Throwable;

final class CountAnalyticsEvent
{
    public function __construct(private readonly CounterBuffer $buffer) {}

    public function handle(AnalyticsEvent $event): void
    {
        if (! config('glance.enabled', false) || ! array_key_exists($event->name, config('glance.events', []))) {
            return;
        }

        $buckets = [];
        $definitions = config('glance.event_measurements', [])[$event->name] ?? [];

        foreach ($definitions as $measurement => $definition) {
            $value = $event->properties[$measurement] ?? null;

            if (is_int($value) && $value >= 0 && $value <= $definition['max']) {
                $buckets[$measurement] = EventMeasurements::upperBound($value);
            }
        }

        try {
            $day = now()->toDateString();

            if ($buckets === []) {
                $this->buffer->increment(CounterBuffer::EVENTS, $day, $event->name);
            } else {
                $this->buffer->recordEventMeasurements($day, $event->name, $buckets);
            }
        } catch (Throwable) {
            // Analytics availability must not affect host behavior.
        }
    }
}
