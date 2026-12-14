@extends('glance::layouts.dashboard', ['currentPage' => 'events'])

@section('primary-filters')
    @php($eventQuery = $eventFilters + $filters->query())
    @if ($groupOptions !== [] || $typeOptions !== [])
        <div class="filter-stack event-filters">
            @foreach (['event_group' => $groupOptions, 'event_type' => $typeOptions] as $facet => $options)
                @if ($options !== [])
                    @php($facetQuery = array_diff_key($eventQuery, [$facet => true, 'event' => true]))
                    <section class="filter-section" aria-labelledby="{{ $facet }}-heading">
                        <h3 id="{{ $facet }}-heading">{{ $locale->text($facet) }}</h3>
                        <div class="filter-presets">
                            <a data-filter-link href="{{ route('glance.events', $facetQuery) }}"
                                @unless (isset($eventFilters[$facet])) aria-current="true" @endunless>{{ $locale->text($facet.'_all') }}</a>
                            @foreach ($options as $id => $label)
                                <a data-filter-link href="{{ route('glance.events', [$facet => $id] + $facetQuery) }}"
                                    @if (($eventFilters[$facet] ?? null) === (string) $id) aria-current="true" @endif>{{ $locale->label($label) }}</a>
                            @endforeach
                        </div>
                    </section>
                @endif
            @endforeach
        </div>
    @endif
@endsection

@section('content')
    <section aria-labelledby="events-trend">
        <div class="trend-header">
            <h2 id="events-trend">{{ $locale->text('event_trend') }}</h2>
            <span class="report-context">{{ $locale->text('chart_unit_'.$unit) }}</span>
        </div>
        @if ($selectedEvent !== null)
            <p class="traffic-selection">
                <strong>{{ $locale->label($selectedLabel) }}</strong>
                <a href="{{ route('glance.events', array_diff_key($eventFilters, ['event' => true]) + $filters->query()) }}">{{ $locale->text('event_all') }}</a>
            </p>
        @endif
        <p class="metric">
            {{ $total === null ? '—' : $locale->number($total) }}
            @include('glance::partials.metric-trend', ['current' => $total, 'previous' => $previousTotal])
        </p>
        @include('glance::partials.custom-comparison-total', ['current' => $total, 'previous' => $previousTotal])
        @if ($series !== [])
            @include('glance::partials.column-chart', ['bars' => $series, 'precision' => 0])
        @else
            <p class="report-context">{{ $locale->text($counts === null ? 'awaiting_migration' : 'event_empty') }}</p>
        @endif
    </section>

    @if ($selectedEvent === null && count($groupBars) > 1)
        <section aria-labelledby="events-by-group">
            <h2 id="events-by-group">{{ $locale->text('event_by_group') }}</h2>
            @include('glance::partials.ranked-chart', ['bars' => $groupBars])
        </section>
    @endif

    @if ($rows !== [])
        <section aria-labelledby="event-ranking">
            <h2 id="event-ranking">{{ $locale->text('events') }}</h2>
            <div class="table-scroll">
                <table class="route-table event-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ $locale->text('event_name') }}</th>
                            <th scope="col">{{ $locale->text('event_group') }}</th>
                            <th scope="col">{{ $locale->text('event_type') }}</th>
                            <th scope="col">{{ $locale->text('event_occurrences') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <th scope="row">
                                    <a href="{{ $row['url'] }}" @if ($selectedEvent === $row['name']) aria-current="true" @endif>{{ $locale->label($row['label']) }}</a>
                                    <small>{{ $row['name'] }}</small>
                                </th>
                                <td>{{ $row['group'] === null ? '—' : $locale->label($groups[$row['group']]) }}</td>
                                <td>{{ $row['type'] === null ? '—' : $locale->label($types[$row['type']]) }}</td>
                                <td>{{ $locale->number($row['value']) }}
                                    @include('glance::partials.metric-trend', ['current' => $row['value'], 'previous' => $row['previous']])
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if ($eventMeasurements === null || $eventMeasurements !== [])
        <section aria-labelledby="event-measurements">
            <h2 id="event-measurements">{{ $locale->text('event_measurements_heading') }}</h2>
            @if ($eventMeasurements === null)
                <p>{{ $locale->text('awaiting_migration') }}</p>
            @else
                @include('glance::partials.event-measurement-table')
            @endif
        </section>
    @endif
@endsection
