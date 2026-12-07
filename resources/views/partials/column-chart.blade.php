@php
    $values = array_column($bars, 'value');
    $max = max(1, ...$values);
    $dense = count($bars) > 12;
    $tickStep = (int) ceil(count($bars) / 7);
@endphp
<div class="report-columns @if ($dense) report-columns--dense @endif" style="--column-count: {{ count($bars) }}">
    <div class="report-scale" aria-hidden="true">
        <span>{{ $locale->number($max, $precision) }}</span>
        <span>0</span>
    </div>
    <ol class="report-plot">
        @foreach ($bars as $bar)
            @php($formatted = $bar['value'] === null ? '—' : $locale->number($bar['value'], $precision))
            <li title="{{ $bar['label'] }} · {{ $formatted }}">
                <div class="report-column">
                    <span @class(['sr-only' => $dense])>{{ $formatted }}</span>
                    <span class="report-bar" aria-hidden="true" style="--bar-height: {{ 100 * ($bar['value'] ?? 0) / $max }}%"></span>
                </div>
                <span @class(['report-tick', 'sr-only' => $dense && !$loop->first && !$loop->last && ($loop->index % $tickStep !== 0 || $loop->remaining <= $tickStep)])>{{ $bar['label'] }}</span>
            </li>
        @endforeach
    </ol>
</div>
