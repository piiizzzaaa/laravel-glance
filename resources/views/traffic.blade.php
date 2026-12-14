@extends('glance::layouts.dashboard', ['currentPage' => 'traffic'])

@php
    $selectionLabel = $showPie
        ? implode(', ', array_map(fn (string $value) => $locale->dimensionValue($value, [], $dimension), $selectedValues))
        : ($selected === null ? '' : $locale->dimensionValue($selected, []));
    $rankingLabel = match ($dimension) {
        'referrer' => 'traffic_top_domains',
        'browser' => 'traffic_browser_families',
        'os' => 'traffic_os_families',
        'device' => 'traffic_device_types',
        'language' => 'traffic_language_ranking',
        default => 'traffic_channels',
    };
    $reportRoute = 'glance.traffic.'.$dimension;
@endphp

@section('content')
    <section aria-labelledby="traffic-over-time">
        <div class="trend-header">
            <h2 id="traffic-over-time">{{ $locale->text('traffic_'.$dimension.'_trend') }}</h2>
            <span class="report-context">{{ $locale->text('chart_unit_'.$unit) }}</span>
        </div>
        @if ($report === null)
            <p>{{ $locale->text('awaiting_migration') }}</p>
        @else
            <dl class="traffic-metrics">
                <div>
                    <dt>{{ $locale->text('traffic_'.$dimension.'_views') }}</dt>
                    <dd>{{ $locale->number($showPie ? array_sum($report['days']) : $report['total']) }}</dd>
                </div>
                @if ($dimension === 'referrer')
                    <div>
                        <dt>{{ $locale->text('traffic_domain_count') }}</dt>
                        <dd>{{ $locale->number($report['distinct']) }}</dd>
                    </div>
                @endif
            </dl>
            <p class="report-context">{{ $locale->text('traffic_'.$dimension.'_scope') }}</p>
            @if ($selected !== null)
                <p class="traffic-selection">
                    <strong>{{ $selectionLabel }}</strong>
                    @unless ($showPie)
                        <span>{{ $locale->number(array_sum($report['days'])) }} · {{ $locale->text('page_views') }}</span>
                        <a href="{{ route($reportRoute, $filters->query(), absolute: false) }}#traffic-over-time">{{ $locale->text('traffic_show_total') }}</a>
                    @endunless
                </p>
            @endif
            @if ($series !== [])
                @include('glance::partials.column-chart', ['bars' => $series, 'precision' => 0])
            @else
                <p>{{ $locale->text($showPie ? 'traffic_'.$dimension.'_empty' : 'no_route_views') }}</p>
            @endif
        @endif
        @if ($filters->group !== null)
            <p class="report-context">{{ $locale->text('traffic_route_detail_scope') }}</p>
        @endif
    </section>

    @if ($showPie && $report !== null && ($report['ranked'] !== [] || $selected !== null))
        @include('glance::partials.traffic-breakdown')
    @elseif (($report['ranked'] ?? []) !== [])
        <section aria-labelledby="traffic-ranking">
            <h2 id="traffic-ranking">{{ $locale->text($rankingLabel) }}</h2>
            <p class="report-context">{{ $locale->text('traffic_'.$dimension.'_share') }}</p>
            <ol class="ranked-chart traffic-ranking">
                @foreach ($report['ranked'] as $value => $count)
                    @php($share = 100 * $count / $report['total'])
                    <li>
                        <div class="ranked-row">
                            <a class="ranked-name" href="{{ route($reportRoute, $filters->query() + ['value' => $value], absolute: false) }}#traffic-over-time"
                                @if ($selected === (string) $value) aria-current="true" @endif>
                                {{ $locale->dimensionValue((string) $value, []) }}
                            </a>
                            <span class="traffic-ranking-value">{{ $locale->number($count) }} <small>{{ $locale->number($share, 1) }}&nbsp;%</small></span>
                        </div>
                        <div class="ranked-track" aria-hidden="true"><span style="width: {{ $share }}%"></span></div>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    @if ($topRoutes !== [])
        <section aria-labelledby="traffic-pages">
            <h2 id="traffic-pages">{{ $locale->text('top_pages') }}</h2>
            @if ($selected !== null)
                <p class="report-context">{{ $selectionLabel }}</p>
            @endif
            @include('glance::partials.ranked-chart', ['bars' => $topRoutes])
            <p class="report-context">{{ $locale->text('traffic_route_detail_scope') }}</p>
        </section>
    @endif
@endsection
