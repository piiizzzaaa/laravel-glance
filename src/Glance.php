<?php

namespace Piiizzzaaa\Glance;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Piiizzzaaa\Glance\Events\AnalyticsEvent;

final class Glance
{
    public function __construct(
        private readonly Repository $config,
        private readonly Dispatcher $events,
    ) {}

    /**
     * @param  array<string, mixed>  $properties
     */
    public function record(string $name, array $properties = []): void
    {
        if ($this->config->get('glance.enabled', false)) {
            $this->events->dispatch(new AnalyticsEvent($name, $properties));
        }
    }
}
