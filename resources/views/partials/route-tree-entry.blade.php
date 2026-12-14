@php($branch = $treeTargets[$entry['name']] ?? null)
<li>
    @if ($branch !== null)
        <details @if ($search !== '' || count($treeTargets) === 1) open @endif>
            <summary class="route-tree-row route-tree-template">
                @include('glance::partials.route-tree-label')
            </summary>
            <ul class="route-tree route-tree-paths" role="list">
                @foreach ($branch['paths'] as $path)
                    <li class="route-tree-row">
                        <span class="route-tree-label">
                            <code>{{ $path['path'] }}</code>
                            @if (isset($targetTitles[$entry['name']][$path['path']]))
                                <small>{{ $targetTitles[$entry['name']][$path['path']] }}</small>
                            @endif
                        </span>
                        @include('glance::partials.route-tree-stats', [
                            'views' => $path['views'],
                            'metrics' => $performance[$entry['name']][$path['path']] ?? [],
                            'previousMetrics' => $previousPerformance[$entry['name']][$path['path']] ?? [],
                        ])
                    </li>
                @endforeach
                @if ($branch['hasMore'])
                    <li class="route-tree-overflow">{{ $locale->text('route_tree_limit', ['count' => $locale->number($targetLimit)]) }}</li>
                @endif
            </ul>
        </details>
    @else
        <div class="route-tree-row route-tree-template">
            @include('glance::partials.route-tree-label')
        </div>
    @endif
</li>
