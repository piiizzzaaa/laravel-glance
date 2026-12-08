<span class="route-tree-stats">
    <span class="route-tree-count">
        <span class="sr-only">{{ $locale->text('page_views') }}</span>
        {{ $views === null ? '—' : $locale->number($views) }}
    </span>
    <span class="route-tree-performance">
        <span><span class="sr-only route-tree-metric-label">{{ $locale->text('route_avg_time') }}</span>
            {{ isset($metrics['response_ms']) ? $locale->number($metrics['response_ms'], 1).' ms' : '—' }}</span>
        <span><span class="sr-only route-tree-metric-label">{{ $locale->text('route_avg_size') }}</span>
            {{ $locale->bytes($metrics['html_bytes'] ?? null) }}</span>
    </span>
</span>
