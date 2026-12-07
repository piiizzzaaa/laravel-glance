<?php

namespace Piiizzzaaa\Glance\PageViews;

use Illuminate\Routing\Router;
use Illuminate\Support\Str;

final class RouteDirectory
{
    public function __construct(
        private readonly Router $router,
        private readonly PageViewPolicy $policy,
    ) {}

    /**
     * @param  array<string, int>  $counts
     * @param  array<string, list<string>>  $groups
     * @return list<array{path: string, name: string, methods: string, domain: string|null, group: string|null, views: int}>
     */
    public function entries(array $counts, array $groups): array
    {
        $entries = [];

        foreach ($this->router->getRoutes() as $route) {
            $mode = $this->policy->mode($route);

            if ($mode === null || $this->policy->skipReason($route, $mode, requireEnabled: false) !== null) {
                continue;
            }

            $name = $route->getName();
            $entries[] = [
                'path' => '/'.ltrim($route->uri(), '/'),
                'name' => $name,
                'methods' => implode(' · ', $route->methods()),
                'domain' => $route->getDomain(),
                'group' => RouteGroups::matchGroup($name, $groups),
                'views' => $counts[$name] ?? 0,
            ];
        }

        usort($entries, fn (array $a, array $b): int => [$a['path'], $a['domain'], $a['methods'], $a['name']]
            <=> [$b['path'], $b['domain'], $b['methods'], $b['name']]);

        return $entries;
    }

    /**
     * @param  list<array{path: string, name: string, methods: string, domain: string|null, group: string|null, views: int}>  $entries
     * @return list<array{path: string, name: string, methods: string, domain: string|null, group: string|null, views: int}>
     */
    public function search(array $entries, string $search): array
    {
        if ($search === '') {
            return $entries;
        }

        return array_values(array_filter($entries, fn (array $entry): bool => Str::contains(
            $entry['methods'].' '.$entry['path'].' '.$entry['name'].' '.$entry['domain'],
            $search,
            ignoreCase: true,
        )));
    }

    /**
     * @param  list<array{path: string}>  $entries
     * @return array{children: array<string, array>, entries: list<array>}
     */
    public function tree(array $entries): array
    {
        $tree = ['children' => [], 'entries' => []];

        foreach ($entries as $entry) {
            $node = &$tree;

            foreach (explode('/', ltrim($entry['path'], '/')) as $segment) {
                if ($segment !== '') {
                    $node['children'][$segment] ??= ['children' => [], 'entries' => []];
                    $node = &$node['children'][$segment];
                }
            }

            $node['entries'][] = $entry;
            unset($node);
        }

        return $tree;
    }
}
