@extends('glance::layouts.dashboard', ['currentPage' => 'geography'])

@section('content')
    @php
        $mappedCounts = array_intersect_key($ranked, \Piiizzzaaa\Glance\PageViews\Geography::countries());
        $max = max([1, ...array_values($mappedCounts)]);
        $baseQuery = array_diff_key($filters->query(), ['geo' => true]);
    @endphp
    <section aria-labelledby="geo-map-heading">
        <div class="trend-header">
            <h2 id="geo-map-heading">{{ $locale->text('geo_map') }}</h2>
            @if ($filters->geography !== null)
                <a href="{{ route('glance.geography', $baseQuery) }}">{{ $locale->text('geo_all') }}</a>
            @endif
        </div>
        <p class="metric">
            {{ $total === null ? '—' : $locale->number($total) }}
            @include('glance::partials.metric-trend', ['current' => $total, 'previous' => $previousTotal])
        </p>
        <p class="report-context">
            @if ($filters->geography !== null)
                {{ $locale->geography($filters->geography) }} ·
            @endif
            {{ $locale->text('page_views') }} · {{ $locale->text(
                $knownCountries === 1 ? 'geo_one_country' : 'geo_country_count', ['count' => $locale->number($knownCountries)]
            ) }}
        </p>
        @include('glance::partials.custom-comparison-total', ['current' => $total, 'previous' => $previousTotal])
        <figure class="geo-figure">
            <svg class="geo-map" viewBox="0 0 900 372" role="group" aria-labelledby="geo-map-heading">
                @foreach (\Piiizzzaaa\Glance\PageViews\Geography::countries() as $code => $shape)
                    @continue($shape['path'] === '')
                    @php
                        $count = $mappedCounts[$code] ?? 0;
                        $level = $count === 0 ? 0 : (int) ceil(5 * sqrt($count / $max));
                        $label = $locale->geography($code).' · '.$locale->number($count);
                    @endphp
                    @if (strlen($code) === 2)
                        <a href="{{ route('glance.geography', ['geo' => $code] + $baseQuery, absolute: false) }}"
                           aria-label="{{ $label }}" @if ($count === 0) tabindex="-1" @endif
                           @if ($filters->geography === $code) aria-current="true" @endif>
                            <path class="geo-level-{{ $level }}" d="{{ $shape['path'] }}"><title>{{ $label }}</title></path>
                        </a>
                    @else
                        <path class="geo-level-0" d="{{ $shape['path'] }}" aria-hidden="true"></path>
                    @endif
                @endforeach
            </svg>
            <figcaption class="geo-legend">
                <span class="geo-scale">
                    {{ $locale->text('geo_low') }}
                    @for ($level = 1; $level <= 5; $level++)
                        <i class="geo-level-{{ $level }}" aria-hidden="true"></i>
                    @endfor
                    {{ $locale->text('geo_high') }}
                </span>
                <small>Natural Earth</small>
            </figcaption>
        </figure>
        @if ($total === null)
            <p>{{ $locale->text('awaiting_migration') }}</p>
        @elseif ($ranking === [])
            <p>{{ $locale->text('geo_empty') }}</p>
        @endif
    </section>

    @if ($ranking !== [])
        <section aria-labelledby="geo-ranking">
            <h2 id="geo-ranking">{{ $locale->text('geo_countries') }}</h2>
            @include('glance::partials.ranked-chart', ['bars' => $ranking])
        </section>
    @endif

    @if ($series !== [])
        <section aria-labelledby="geo-trend">
            <h2 id="geo-trend">{{ $locale->text('page_views_trend') }}</h2>
            @include('glance::partials.column-chart', ['bars' => $series, 'precision' => 0])
        </section>
    @endif
@endsection
