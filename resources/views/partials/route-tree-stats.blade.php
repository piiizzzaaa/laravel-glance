<span class="route-tree-stats">
    <span class="route-tree-count">
        <span class="sr-only">{{ $locale->text('page_views') }}</span>
        {{ $views === null ? '—' : $locale->number($views) }}
    </span>
    <span class="route-tree-performance">
        <span class="route-tree-metric">
            <span class="sr-only route-tree-metric-label">{{ $locale->text('route_avg_time') }}</span>
            <span class="route-tree-metric-value"
                @if (isset($metrics['response_ms']) && !isset($previousMetrics['response_ms'])) title="{{ $locale->text('comparison_no_data') }}" @endif>{{ isset($metrics['response_ms']) ? $locale->number($metrics['response_ms'], 1).' ms' : '—' }}</span>
            @include('glance::partials.metric-trend', [
                'current' => $metrics['response_ms'] ?? null,
                'previous' => $previousMetrics['response_ms'] ?? null,
                'previousLabel' => isset($previousMetrics['response_ms']) ? $locale->number($previousMetrics['response_ms'], 1).' ms' : null,
                'lowerIsBetter' => true,
            ])
        </span>
        <span class="route-tree-metric">
            <span class="sr-only route-tree-metric-label">{{ $locale->text('route_avg_size') }}</span>
            <span class="route-tree-metric-value"
                @if (isset($metrics['html_bytes']) && !isset($previousMetrics['html_bytes'])) title="{{ $locale->text('comparison_no_data') }}" @endif>{{ $locale->bytes($metrics['html_bytes'] ?? null) }}</span>
            @include('glance::partials.metric-trend', [
                'current' => $metrics['html_bytes'] ?? null,
                'previous' => $previousMetrics['html_bytes'] ?? null,
                'previousLabel' => $locale->bytes($previousMetrics['html_bytes'] ?? null),
                'lowerIsBetter' => true,
            ])
        </span>
    </span>
</span>
