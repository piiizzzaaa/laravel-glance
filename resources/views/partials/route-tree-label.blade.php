<span class="route-tree-label">
    <code>{{ $entry['path'] }}</code>
    @if (isset($routeTitles[$entry['name']]['']))
        <small>{{ $routeTitles[$entry['name']][''] }}</small>
    @endif
    <small class="route-tree-meta">
        <span>{{ $entry['name'] }}</span>
        @if ($entry['domain'] !== null)
            <span>{{ $entry['domain'] }}</span>
        @endif
        <span>{{ $entry['methods'] }}</span>
        @if ($entry['group'] !== null)
            <span>{{ $locale->label($groupLabels[$entry['group']]) }}</span>
        @endif
    </small>
    @if (isset($targetRoutes[$entry['name']]) && !isset($treeTargets[$entry['name']]))
        <small>{{ $locale->text('no_recorded_targets') }}</small>
    @endif
</span>
@include('glance::partials.route-tree-stats', [
    'views' => $hasCounts ? $entry['views'] : null,
    'metrics' => $performance[$entry['name']][''] ?? [],
    'previousMetrics' => $previousPerformance[$entry['name']][''] ?? [],
])
