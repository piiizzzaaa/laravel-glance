@extends('glance::layouts.dashboard', ['currentPage' => 'page-views'])

@section('content')
    <section aria-labelledby="page-views-period">
        <div class="trend-header">
            <h2 id="page-views-period">{{ $locale->text('page_views_trend') }}</h2>
            <span class="report-context">{{ $locale->text('chart_unit_'.$unit) }}</span>
        </div>
        <p class="metric">
            {{ $total === null ? '—' : $locale->number($total) }}
            @include('glance::partials.metric-trend', ['current' => $total, 'previous' => $previousTotal])
        </p>
        @include('glance::partials.custom-comparison-total', ['current' => $total, 'previous' => $previousTotal])
        @if ($filters->group !== null)
            <p class="report-context">{{ $locale->label($groupLabels[$filters->group]) }}</p>
        @endif
        @if ($filters->geography !== null)
            <p class="report-context">{{ $locale->geography($filters->geography) }} · {{ $locale->text('geo_daily_data') }}</p>
        @endif
        @if ($series !== [])
            @include('glance::partials.column-chart', ['bars' => $series, 'precision' => 0])
            @if ($partialHourlyWindow || ($unit === 'hour' && $total !== array_sum(array_column($series, 'value'))))
                <p class="report-context">{{ $locale->text('partial_hourly_data') }}</p>
            @endif
        @elseif ($total === null)
            <p>{{ $locale->text('awaiting_migration') }}</p>
        @elseif ($unit === 'hour')
            <p>{{ $locale->text('no_hourly_data') }}</p>
        @endif
    </section>

    <section aria-labelledby="top-routes">
        <h2 id="top-routes">{{ $locale->text('top_pages') }}</h2>
        @if ($topRoutes !== [])
            @include('glance::partials.ranked-chart', ['bars' => $topRoutes])
        @else
            <p>{{ $locale->text('no_route_views') }}</p>
        @endif
    </section>

    @if ($hasHourlyProfile)
        <section aria-labelledby="hour-profile">
            <h2 id="hour-profile">{{ $locale->text('hour_profile') }}</h2>
            @if ($hourProfile !== [])
                <p class="report-context">{{ $locale->text('hour_profile_scope') }}</p>
                @include('glance::partials.column-chart', ['bars' => $hourProfile, 'precision' => 1])
            @else
                <p>{{ $locale->text('no_hour_profile') }}</p>
            @endif
        </section>
    @endif

    @if ($weekdayProfile !== [])
        <section aria-labelledby="weekday-profile">
            <h2 id="weekday-profile">{{ $locale->text('weekday_profile') }}</h2>
            @include('glance::partials.column-chart', ['bars' => $weekdayProfile, 'precision' => 1])
        </section>
    @endif

    @if (count($groupBars) > 1)
        <section aria-labelledby="page-view-groups">
            <h2 id="page-view-groups">{{ $locale->text('page_views_by_group') }}</h2>
            @include('glance::partials.ranked-chart', ['bars' => $groupBars])
        </section>
    @endif
@endsection
