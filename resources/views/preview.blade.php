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
            <h2 id="page-views">{{ $locale->text('page_views') }}</h2>
            <p class="metric">{{ $pageViewsTotal === null ? $locale->text('awaiting_migration') : $locale->number($pageViewsTotal) }}</p>
            <p class="report-scope">{{ $locale->date($filters->from->toDateString(), 'L') }}@if ($filters->from != $filters->through) – {{ $locale->date($filters->through->toDateString(), 'L') }}@endif
                @if ($filters->group !== null) · {{ $locale->label($groupLabels[$filters->group]) }} @endif</p>
        </section>
    </div>
    @if ($liveEnabled)
        <script src="{{ route('glance.live.script', absolute: false) }}" defer></script>
    @endif
    @if ($trend !== [])
        <section aria-labelledby="page-views-trend">
            <h2 id="page-views-trend">{{ $locale->text('page_views_trend') }}</h2>
            @php($dense = count($trend) > 14)
            <ul class="trend @if ($dense) trend--dense @endif" style="--trend-columns: {{ count($trend) }}">
                @foreach ($trend as $date => $views)
                    @php($label = $locale->date($date, $trendLabelFormat === 'YYYY' ? 'YYYY' : $trendLabelFormat.' YYYY'))
                    <li title="{{ $label }} · {{ $locale->number($views) }}">
                        <div class="trend-column">
                            <span @class(['sr-only' => $dense])>{{ $locale->number($views) }}</span>
                            <span class="trend-bar" aria-hidden="true" style="--bar-height: {{ 7 * $views / $trendMax }}rem"></span>
                        </div>
                        <time datetime="{{ $date }}" @class(['sr-only' => $dense && !$loop->first && !$loop->last && $loop->index % 7 !== 0])>{{ $locale->date($date, $trendLabelFormat) }}</time>
                    </li>
                @endforeach
            </ul>
        </section>
        <section aria-labelledby="top-routes">
            <h2 id="top-routes">{{ $locale->text('top_pages') }}</h2>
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
                            <dd>{{ $locale->number($route['views']) }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif
        </section>
    @endif
    @if ($groupReport !== null)
        <section aria-labelledby="route-groups">
            <h2 id="route-groups">{{ $locale->text('page_views_by_group') }}</h2>
            <dl>
                @foreach ($groupReport as $group => $views)
                    <div>
                        <dt>{{ $locale->label($groupLabels[$group]) }}</dt>
                        <dd>{{ $locale->number($views) }}</dd>
                    </div>
                @endforeach
                @if ($ungrouped > 0)
                    <div>
                        <dt>{{ $locale->text('ungrouped_routes') }}</dt>
                        <dd>{{ $locale->number($ungrouped) }}</dd>
                    </div>
                @endif
            </dl>
        </section>
    @endif
    @if ($dimensionLabels !== [])
        <section aria-labelledby="traffic-breakdown">
            <h2 id="traffic-breakdown">{{ $locale->text('traffic') }}</h2>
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
            <h2 id="custom-events">{{ $locale->text('events') }}</h2>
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
                            <dd>{{ $locale->number($eventCounts[$name]) }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif
        </section>
    @endif
    @if ($eventMeasurements === null || $eventMeasurements !== [])
        <section aria-labelledby="event-measurements">
            <h2 id="event-measurements">{{ $locale->text('event_measurements_heading') }}</h2>
            @if ($filters->group !== null)
                <p class="report-scope">{{ $locale->text('all_routes') }}</p>
            @endif
            @if ($eventMeasurements === null)
                <p>{{ $locale->text('awaiting_migration') }}</p>
            @else
                <div class="table-scroll">
                    <table class="measurement-table" aria-describedby="estimate-note">
                        <thead>
                            <tr>
                                <th scope="col">{{ $locale->text('measurement') }}</th>
                                <th scope="col">{{ $locale->text('samples') }}</th>
                                <th scope="col">{{ $locale->text('median') }}</th>
                                <th scope="col">{{ $locale->text('p95') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($eventMeasurements as $measurement)
                                <tr>
                                    <th scope="row">{{ $locale->label($measurement['label']) }}</th>
                                    <td>{{ $locale->number($measurement['samples']) }}</td>
                                    @foreach (['median', 'p95'] as $percentile)
                                        <td>
                                            @if ($measurement[$percentile] === null)
                                                —
                                            @else
                                                ≤ {{ $locale->text('value_with_unit', [
                                                    'value' => $locale->number(ceil($measurement[$percentile] * 100 / $measurement['divisor']) / 100, 2),
                                                    'unit' => $measurement['unit'],
                                                ]) }}
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p id="estimate-note">{{ $locale->text('estimate_note') }}</p>
            @endif
        </section>
    @endif
    <section aria-labelledby="status">
        <h2 id="status">{{ $locale->text('integration_status') }}</h2>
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
