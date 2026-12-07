<ul class="route-tree" role="list">
    @foreach ($node['entries'] as $entry)
        @include('glance::partials.route-tree-entry')
    @endforeach
    @foreach ($node['children'] as $segment => $child)
        @php
            while ($child['entries'] === [] && count($child['children']) === 1) {
                $next = array_key_first($child['children']);
                $segment .= '/'.$next;
                $child = $child['children'][$next];
            }
        @endphp
        @if ($child['children'] === [])
            @foreach ($child['entries'] as $entry)
                @include('glance::partials.route-tree-entry')
            @endforeach
        @else
            <li>
                <details @if ($depth === 0 || $search !== '') open @endif>
                    <summary class="route-tree-row route-tree-folder">
                        <code>/{{ $segment }}/</code>
                    </summary>
                    @include('glance::partials.route-tree', ['node' => $child, 'depth' => $depth + 1])
                </details>
            </li>
        @endif
    @endforeach
</ul>
