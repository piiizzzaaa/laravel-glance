<?php

namespace Piiizzzaaa\Glance\Events;

final readonly class AnalyticsEvent
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function __construct(
        public string $name,
        public array $properties,
    ) {}
}
