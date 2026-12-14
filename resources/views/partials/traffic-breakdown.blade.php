@php
    $categories = $report['ranked'] + array_fill_keys($selectedValues, 0);
    $visible = $selectedValues === [] ? $categories : array_intersect_key($categories, array_flip($selectedValues));
    $total = array_sum($visible);
    $palette = ['#008eb7', '#e59400', '#7856c6', '#1d986d', '#cd5470', '#547ed6', '#ae682e', '#528772', '#8795aa', '#b08aba'];
    $colors = [];
    $slices = [];
    $cumulative = 0;
    foreach ($categories as $category => $count) {
        $index = count($colors);
        $color = $palette[$index] ?? 'hsl('.(($index * 137) % 360).' 55% 48%)';
        $colors[$category] = $color;
        if (isset($visible[$category]) && $count > 0) {
            $start = 100 * $cumulative / $total;
            $cumulative += $count;
            $end = 100 * $cumulative / $total;
            $slices[] = "$color {$start}% {$end}%";
        }
    }
    $showAllUrl = route($reportRoute, $reportParameters + $filters->query(), absolute: false).'#traffic-ranking';
@endphp

<section aria-labelledby="traffic-ranking">
    <div class="trend-header">
        <h2 id="traffic-ranking">{{ $rankingTitle }}</h2>
        @if ($selectedValues !== [])
            <a href="{{ $showAllUrl }}">{{ $locale->text($textPrefix.'_show_all') }}</a>
        @endif
    </div>
    <p class="report-context">{{ $locale->text($textPrefix.'_share') }}</p>
    <div class="traffic-breakdown">
        @if ($slices !== [])
            <div class="traffic-pie" aria-hidden="true" style="--traffic-pie: conic-gradient({{ implode(', ', $slices) }})"></div>
        @endif
        <form action="{{ route($reportRoute, $reportParameters, absolute: false) }}#traffic-ranking" method="get" aria-label="{{ $locale->text($textPrefix.'_select') }}">
            @foreach ($filters->query() as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
            <ul class="ranked-chart">
                @foreach ($categories as $category => $count)
                    @php
                        $category = (string) $category;
                        $active = in_array($category, $selectedValues, true);
                        $next = $active ? array_values(array_diff($selectedValues, [$category])) : [...$selectedValues, $category];
                        $filterValue = $customDimension === null ? implode(',', $next) : json_encode($next);
                    @endphp
                    <li>
                        <button class="traffic-category" type="submit" name="value" value="{{ $filterValue }}"
                            aria-pressed="{{ $active ? 'true' : 'false' }}">
                            <span class="traffic-category-key" aria-hidden="true" style="--traffic-category-color: {{ $colors[$category] }}"></span>
                            @unless ($customDimension !== null || in_array($dimension, ['language', 'locale'], true))
                                @include('glance::partials.traffic-category-icon', ['category' => $category])
                            @endunless
                            <span class="traffic-category-name">{{ $locale->dimensionValue($category, $customLabels, $dimension) }}</span>
                            @if (isset($visible[$category]) && $total > 0)
                                <span class="traffic-ranking-value">
                                    {{ $locale->number($count) }} <small>{{ $locale->number(100 * $count / $total, 1) }}&nbsp;%</small>
                                    @include('glance::partials.metric-trend', ['current' => $count, 'previous' => $previousTraffic === null ? null : ($previousTraffic['values'][$category] ?? 0)])
                                </span>
                            @endif
                        </button>
                    </li>
                @endforeach
            </ul>
        </form>
    </div>
</section>
