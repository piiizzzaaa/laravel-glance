<?php

namespace Piiizzzaaa\Glance\Events;

use Illuminate\Support\Str;

final class EventCatalog
{
    private const DEFAULT_TYPES = [
        'download' => ['download.*', 'pdf.download_*'],
        'search' => ['search.*'],
        'share' => ['share.*'],
        'interaction' => ['interaction.*'],
        'conversion' => ['conversion.*'],
        'error' => ['error.*'],
    ];

    /**
     * @return array<string, array{label: string, type: string|null, group: string|null}>
     */
    public function definitions(): array
    {
        $groups = config('glance.event_groups', []);
        $types = $this->typeLabels();
        $events = [];

        foreach (config('glance.events', []) as $name => $configured) {
            $definition = is_array($configured) ? $configured : ['label' => $configured];
            $group = $definition['group'] ?? $this->matchingGroup((string) $name, $groups);
            $type = $definition['type'] ?? $this->matchingType((string) $name);
            $events[$name] = [
                'label' => $definition['label'] ?? (string) $name,
                'group' => is_string($group) && isset($groups[$group]) ? $group : null,
                'type' => is_string($type) && isset($types[$type]) ? $type : null,
            ];
        }

        return $events;
    }

    public function typeLabels(): array
    {
        $defaults = [];
        foreach (array_keys(self::DEFAULT_TYPES) as $type) {
            $defaults[$type] = 'glance::dashboard.event_type_'.$type;
        }

        return config('glance.event_types', []) + $defaults;
    }

    public function groupLabels(): array
    {
        $labels = [];
        foreach (config('glance.event_groups', []) as $group => $definition) {
            $labels[$group] = is_string($definition) ? $definition : ($definition['label'] ?? (string) $group);
        }

        return $labels;
    }

    private function matchingGroup(string $name, array $groups): ?string
    {
        foreach ($groups as $group => $definition) {
            if (is_array($definition) && Str::is($definition['events'] ?? [], $name)) {
                return (string) $group;
            }
        }

        return null;
    }

    private function matchingType(string $name): ?string
    {
        foreach (self::DEFAULT_TYPES as $type => $patterns) {
            if (Str::is($patterns, $name)) {
                return $type;
            }
        }

        return null;
    }
}
