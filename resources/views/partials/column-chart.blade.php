@php
    $count = count($bars);
    $values = array_column($bars, 'value');
    $max = max(1, ...$values);
    $peakIndex = array_search($max, $values);
    $dense = $count > 14;
    $tickStep = (int) ceil($count / 6);
@endphp
<div @class(['report-chart', 'report-chart--dense' => $dense, 'report-chart--medium' => !$dense && $count > 9])>
    <div class="report-columns" style="--column-count: {{ $count }}">
        <div class="report-scale" aria-hidden="true">
            <span>{{ $locale->number($max, $precision) }}</span>
            <span>{{ $locale->number($max / 2, max($precision, fmod($max, 2) === 0.0 ? 0 : 1)) }}</span>
            <span>0</span>
        </div>
        <ol class="report-plot" role="list">
            @foreach ($bars as $bar)
                @php
                    $formatted = $bar['value'] === null ? '—' : $locale->number($bar['value'], $precision);
                    $detail = ($bar['detail'] ?? $bar['label']).' · '.$formatted;
                    $showTick = !$dense || $loop->first || $loop->last
                        || ($loop->index % $tickStep === 0 && $loop->remaining >= $tickStep);
                @endphp
                <li title="{{ $detail }}" @class(['report-column-start' => isset($bar['caption']) && !$loop->first])>
                    <span class="sr-only">{{ $detail }}</span>
                    <div class="report-column" aria-hidden="true">
                        @if (!$dense || $loop->index === $peakIndex)
                            <span class="report-value" style="--bar-height: {{ 100 * ($bar['value'] ?? 0) / $max }}%">{{ $formatted }}</span>
                        @endif
                        <span class="report-bar" style="--bar-height: {{ 100 * ($bar['value'] ?? 0) / $max }}%"></span>
                    </div>
                    @if ($showTick || isset($bar['caption']))
                        <span class="report-tick" aria-hidden="true">
                            @if ($showTick){{ $bar['label'] }}@endif
                            @if (isset($bar['caption']))<small>{{ $bar['caption'] }}</small>@endif
                        </span>
                    @endif
                </li>
            @endforeach
        </ol>
    </div>
</div>
