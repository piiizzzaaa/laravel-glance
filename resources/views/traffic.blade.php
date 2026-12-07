@extends('glance::layouts.dashboard', ['currentPage' => 'traffic'])

@php
    $referrers = $dimension === 'referrer';
    $reportRoute = 'glance.traffic.'.$dimension;
@endphp

@section('content')
    <section aria-labelledby="traffic-over-time">
        <div class="trend-header">
            <h2 id="traffic-over-time">{{ $locale->text($referrers ? 'traffic_referrer_trend' : 'traffic_source_trend') }}</h2>
            <span class="report-context">{{ $locale->text('chart_unit_'.$unit) }}</span>
        </div>
        @if ($report === null)
            <p>{{ $locale->text('awaiting_migration') }}</p>
        @else
            <dl class="traffic-metrics">
                <div>
                    <dt>{{ $locale->text($referrers ? 'traffic_referrer_views' : 'traffic_source_views') }}</dt>
                    <dd>{{ $locale->number($report['total']) }}</dd>
                </div>
                @if ($referrers)
                    <div>
                        <dt>{{ $locale->text('traffic_domain_count') }}</dt>
                        <dd>{{ $locale->number($report['distinct']) }}</dd>
                    </div>
                @endif
            </dl>
            <p class="report-context">{{ $locale->text($referrers ? 'traffic_referrer_scope' : 'traffic_source_scope') }}</p>
            @if ($selected !== null)
                <p class="traffic-selection">
                    <strong>{{ $locale->dimensionValue($selected, []) }}</strong>
                    <span>{{ $locale->number(array_sum($report['days'])) }} · {{ $locale->text('page_views') }}</span>
                    <a href="{{ route($reportRoute, $filters->query(), absolute: false) }}#traffic-over-time">{{ $locale->text('traffic_show_total') }}</a>
                </p>
            @endif
            @if ($series !== [])
                @include('glance::partials.column-chart', ['bars' => $series, 'precision' => 0])
            @else
                <p>{{ $locale->text('no_route_views') }}</p>
            @endif
        @endif
        @if ($filters->group !== null)
            <p class="report-context">{{ $locale->text('traffic_route_detail_scope') }}</p>
        @endif
    </section>

    @if (($report['ranked'] ?? []) !== [])
        <section aria-labelledby="traffic-ranking">
            <h2 id="traffic-ranking">{{ $locale->text($referrers ? 'traffic_top_domains' : 'traffic_channels') }}</h2>
            <p class="report-context">{{ $locale->text($referrers ? 'traffic_referrer_share' : 'traffic_source_share') }}</p>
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
                <p class="report-context">{{ $locale->dimensionValue($selected, []) }}</p>
            @endif
            @include('glance::partials.ranked-chart', ['bars' => $topRoutes])
            <p class="report-context">{{ $locale->text('traffic_route_detail_scope') }}</p>
        </section>
    @endif
@endsection
