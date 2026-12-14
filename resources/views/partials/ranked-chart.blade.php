@php($max = max(1, ...array_column($bars, 'value')))
<ol class="ranked-chart">
    @foreach ($bars as $bar)
        <li>
            <div class="ranked-row">
                <div class="ranked-name">
                    @if (isset($bar['url']))
                        <a href="{{ $bar['url'] }}">{{ $bar['label'] }}</a>
                    @else
                        {{ $bar['label'] }}
                    @endif
                    @if (isset($bar['detail']) && $bar['detail'] !== $bar['label'])
                        <small>{{ $bar['detail'] }}</small>
                    @endif
                </div>
                <span>{{ $locale->number($bar['value']) }}
                    @if (isset($bar['previous']))
                        @include('glance::partials.metric-trend', ['current' => $bar['value'], 'previous' => $bar['previous']])
                    @endif
                </span>
            </div>
            <div class="ranked-track" aria-hidden="true"><span style="width: {{ 100 * $bar['value'] / $max }}%"></span></div>
        </li>
    @endforeach
</ol>
