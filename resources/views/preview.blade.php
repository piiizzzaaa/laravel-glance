@extends('glance::layouts.dashboard', ['currentPage' => 'overview'])

@section('content')
    <div class="summary-grid">
        @if ($liveEnabled)
            <section aria-labelledby="live-page-views" data-live-url="{{ route('glance.live', absolute: false) }}">
                @include('glance::partials.live-chart')
                @if ($filters->group !== null)
                    <p class="report-scope">{{ $locale->text('all_routes') }}</p>
                @endif
            </section>
        @endif
        <section aria-labelledby="page-views">
            <h2 class="report-heading" id="page-views">
                @include('glance::partials.report-icon', ['name' => 'views'])
                {{ $locale->text('page_views') }}
            </h2>
            <p class="metric">
                {{ $pageViewsTotal === null ? $locale->text('awaiting_migration') : $locale->number($pageViewsTotal) }}
                @include('glance::partials.metric-trend', ['current' => $pageViewsTotal, 'previous' => $previousPageViewsTotal])
            </p>
            @include('glance::partials.custom-comparison-total', ['current' => $pageViewsTotal, 'previous' => $previousPageViewsTotal])
            <p class="report-scope">{{ $hourlyWindow ? $locale->range(...$filters->displayedHourRange(), withTime: true) : $locale->range($filters->from, $filters->through) }}
                @if ($filters->group !== null) · {{ $locale->label($groupLabels[$filters->group]) }} @endif</p>
            @if ($partialHourlyWindow)
                <p class="report-scope">{{ $locale->text('partial_hourly_data') }}</p>
            @endif
        </section>
    </div>
    @if ($liveEnabled)
        <script src="{{ route('glance.live.script', absolute: false) }}" defer></script>
    @endif
    @if ($trend !== [])
        <section aria-labelledby="page-views-trend">
            <div class="trend-header">
                <h2 class="report-heading" id="page-views-trend">
                    @include('glance::partials.report-icon', ['name' => 'trend'])
                    {{ $locale->text('page_views_trend') }}
                </h2>
                <span class="report-context">{{ $locale->text('chart_unit_'.$unit) }}</span>
            </div>
            @include('glance::partials.column-chart', ['bars' => $trend, 'precision' => 0])
        </section>
        <section aria-labelledby="top-routes">
            <h2 class="report-heading" id="top-routes">
                @include('glance::partials.report-icon', ['name' => 'routes'])
                {{ $locale->text('top_pages') }}
            </h2>
            @if ($topRoutes === [])
                <p>{{ $locale->text('no_route_views') }}</p>
            @else
                <dl>
                    @foreach ($topRoutes as $route)
                        <div>
                            <dt>
                                <code>{{ $route['path'] ?? $route['name'] }}</code>
                                @if ($route['path'] !== null)
                                    <small>{{ $route['name'] }}</small>
                                @endif
                            </dt>
                            <dd>{{ $locale->number($route['views']) }}
                                @include('glance::partials.metric-trend', ['current' => $route['views'], 'previous' => $route['previous']])
                            </dd>
                        </div>
                    @endforeach
                </dl>
            @endif
        </section>
    @endif
    @if ($groupReport !== null)
        <section aria-labelledby="route-groups">
            <h2 class="report-heading" id="route-groups">
                @include('glance::partials.report-icon', ['name' => 'routes'])
                {{ $locale->text('page_views_by_group') }}
            </h2>
            <dl>
                @foreach ($groupReport as $group => $views)
                    <div>
                        <dt>{{ $locale->label($groupLabels[$group]) }}</dt>
                        <dd>{{ $locale->number($views) }}
                            @include('glance::partials.metric-trend', ['current' => $views, 'previous' => $previousGroups === null ? null : ($previousGroups[$group] ?? 0)])
                        </dd>
                    </div>
                @endforeach
                @if ($ungrouped > 0)
                    <div>
                        <dt>{{ $locale->text('ungrouped_routes') }}</dt>
                        <dd>{{ $locale->number($ungrouped) }}
                            @include('glance::partials.metric-trend', ['current' => $ungrouped, 'previous' => $previousGroups === null ? null : ($previousGroups[''] ?? 0)])
                        </dd>
                    </div>
                @endif
            </dl>
        </section>
    @endif
    @if ($dimensionLabels !== [])
        <section aria-labelledby="traffic-breakdown">
            <h2 class="report-heading" id="traffic-breakdown">
                @include('glance::partials.report-icon', ['name' => 'source'])
                {{ $locale->text('traffic') }}
            </h2>
            @if ($hourlyWindow)
                <p class="report-scope">{{ $locale->text('daily_period_scope', ['date' => $locale->date($filters->through->toDateString(), 'L')]) }}</p>
            @endif
            @if ($filters->group !== null)
                <p class="report-scope">{{ $locale->text('group_dimension_scope') }}</p>
            @endif
            <div class="dimension-grid">
                @foreach ($dimensionLabels as $dimension => $label)
                    @php($values = $dimensionReport[$dimension] ?? [])
                    <article id="dimension-{{ $dimension }}">
                        <h3>
                            @if (in_array($dimension, ['source', 'referrer'], true))
                                <a href="{{ route('glance.traffic.'.$dimension, $filters->query(), absolute: false) }}">{{ $locale->label($label) }}</a>
                            @else
                                {{ $locale->label($label) }}
                            @endif
                        </h3>
                        @if ($dimensionReport === null)
                            <p>{{ $locale->text('awaiting_migration') }}</p>
                        @elseif ($values === [])
                            <p>{{ $locale->text('traffic_empty') }}</p>
                        @else
                            <dl>
                                @foreach ($values as $value => $views)
                                    <div>
                                        <dt>{{ $locale->dimensionValue((string) $value, $customDimensions[$dimension]['values'] ?? []) }}</dt>
                                        <dd>{{ $locale->number($views) }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        @endif
                    </article>
                @endforeach
            </div>
        </section>
    @endif
    @if ($eventLabels !== [])
        <section aria-labelledby="custom-events">
            <h2 class="report-heading" id="custom-events">
                @include('glance::partials.report-icon', ['name' => 'events'])
                {{ $locale->text('events') }}
            </h2>
            @if ($hourlyWindow)
                <p class="report-scope">{{ $locale->text('daily_period_scope', ['date' => $locale->date($filters->through->toDateString(), 'L')]) }}</p>
            @endif
            @if ($filters->group !== null)
                <p class="report-scope">{{ $locale->text('all_routes') }}</p>
            @endif
            @if ($eventCounts === null)
                <p>{{ $locale->text('awaiting_migration') }}</p>
            @else
                <dl>
                    @foreach ($eventLabels as $name => $label)
                        <div>
                            <dt>{{ $locale->label($label) }}</dt>
                            <dd>{{ $locale->number($eventCounts[$name]) }}
                                @include('glance::partials.metric-trend', ['current' => $eventCounts[$name], 'previous' => $previousEventCounts[$name] ?? null, 'hourlyWindow' => false])
                            </dd>
                        </div>
                    @endforeach
                </dl>
            @endif
        </section>
    @endif
    @if ($eventMeasurements === null || $eventMeasurements !== [])
        <section aria-labelledby="event-measurements">
            <h2 class="report-heading" id="event-measurements">
                @include('glance::partials.report-icon', ['name' => 'measurements'])
                {{ $locale->text('event_measurements_heading') }}
            </h2>
            @if ($hourlyWindow)
                <p class="report-scope">{{ $locale->text('daily_period_scope', ['date' => $locale->date($filters->through->toDateString(), 'L')]) }}</p>
            @endif
            @if ($filters->group !== null)
                <p class="report-scope">{{ $locale->text('all_routes') }}</p>
            @endif
            @if ($eventMeasurements === null)
                <p>{{ $locale->text('awaiting_migration') }}</p>
            @else
                @include('glance::partials.event-measurement-table')
            @endif
        </section>
    @endif
    <section aria-labelledby="status">
        <h2 class="report-heading" id="status">
                @include('glance::partials.report-icon', ['name' => 'health'])
                {{ $locale->text('integration_status') }}
            </h2>
        <dl>
            <div>
                <dt>{{ $locale->text('laravel_package') }}</dt>
                <dd data-active>{{ $locale->text('loaded') }}</dd>
            </div>
            <div>
                <dt>{{ $locale->text('custom_events') }}</dt>
                <dd @if ($recordingEnabled) data-active @endif>{{ $locale->text($recordingEnabled ? 'enabled' : 'disabled') }}</dd>
            </div>
        </dl>
    </section>
@endsection
