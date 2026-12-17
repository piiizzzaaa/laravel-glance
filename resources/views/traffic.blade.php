@extends('glance::layouts.dashboard', ['currentPage' => 'traffic'])

@php
    $customLabels = $customDimension['values'] ?? [];
    $label = $locale->label($dimensionLabels[$dimension]);
    $textPrefix = 'traffic_'.($customDimension === null ? $dimension : 'custom');
    $selectionLabel = $showPie
        ? implode(', ', array_map(fn (string $value) => $locale->dimensionValue($value, $customLabels, $dimension), $selectedValues))
        : ($selected === null ? '' : $locale->dimensionValue($selected, []));
    $rankingLabel = match ($dimension) {
        'referrer' => 'traffic_top_domains',
        'browser' => 'traffic_browser_families',
        'os' => 'traffic_os_families',
        'device' => 'traffic_device_types',
        'language' => 'traffic_language_ranking',
        'locale' => 'traffic_locale_ranking',
        default => 'traffic_channels',
    };
    $rankingTitle = $customDimension === null ? $locale->text($rankingLabel) : $label;
    $selectedTotal = $report === null ? null : array_sum($report['days']);
    $metricTotal = $showPie ? $selectedTotal : ($report['total'] ?? null);
    $previousMetricTotal = $showPie ? ($previousTraffic['selected'] ?? null) : ($previousTraffic['total'] ?? null);
@endphp

@section('content')
    <section aria-labelledby="traffic-over-time">
        <div class="trend-header">
            <h2 id="traffic-over-time">{{ $locale->text($textPrefix.'_trend', ['dimension' => $label]) }}</h2>
            <span class="report-context">{{ $locale->text('chart_unit_'.$unit) }}</span>
        </div>
        @if ($report === null)
            <p>{{ $locale->text('awaiting_migration') }}</p>
        @else
            <dl class="traffic-metrics">
                <div>
                    <dt>{{ $locale->text($textPrefix.'_views') }}</dt>
                    <dd>{{ $locale->number($metricTotal) }}
                        @include('glance::partials.metric-trend', ['current' => $metricTotal, 'previous' => $previousMetricTotal])
                    </dd>
                </div>
                @if ($dimension === 'referrer')
                    <div>
                        <dt>{{ $locale->text('traffic_domain_count') }}</dt>
                        <dd>{{ $locale->number($report['distinct']) }}
                            @include('glance::partials.metric-trend', ['current' => $report['distinct'], 'previous' => $previousTraffic['distinct'] ?? null])
                        </dd>
                    </div>
                @endif
            </dl>
            <p class="report-context">{{ $locale->text($textPrefix.'_scope') }}</p>
            @if ($selected !== null)
                <p class="traffic-selection">
                    <strong>{{ $selectionLabel }}</strong>
                    @unless ($showPie)
                        <span>{{ $locale->number($selectedTotal) }} · {{ $locale->text('page_views') }}</span>
                        @include('glance::partials.metric-trend', ['current' => $selectedTotal, 'previous' => $previousTraffic['selected'] ?? null])
                        <a href="{{ route($reportRoute, $filters->query(), absolute: false) }}#traffic-over-time">{{ $locale->text('traffic_show_total') }}</a>
                    @endunless
                </p>
            @endif
            @include('glance::partials.custom-comparison-total', ['current' => $selectedTotal, 'previous' => $previousTraffic['selected'] ?? null])
            @if ($series !== [])
                @include('glance::partials.column-chart', ['bars' => $series, 'precision' => 0])
            @else
                <p>{{ $locale->text($showPie ? $textPrefix.'_empty' : 'no_route_views') }}</p>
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
            <h2 id="traffic-ranking">{{ $rankingTitle }}</h2>
            <p class="report-context">{{ $locale->text('traffic_'.$dimension.'_share') }}</p>
            <ol class="ranked-chart traffic-ranking">
                @foreach ($report['ranked'] as $value => $count)
                    @php($share = 100 * $count / $report['total'])
                    <li>
                        <div class="ranked-row">
                            <a class="ranked-name" href="{{ route($reportRoute, $filters->query() + ['value' => $value], absolute: false) }}#{{ $dimension === 'source' && $value === 'doi' ? 'doi-referrers' : 'traffic-over-time' }}"
                                @if ($selected === (string) $value) aria-current="true" @endif>
                                {{ $locale->dimensionValue((string) $value, []) }}
                            </a>
                            <span class="traffic-ranking-value">{{ $locale->number($count) }} <small>{{ $locale->number($share, 1) }}&nbsp;%</small>
                                @include('glance::partials.metric-trend', ['current' => $count, 'previous' => $previousTraffic === null ? null : ($previousTraffic['values'][$value] ?? 0)])
                            </span>
                        </div>
                        <div class="ranked-track" aria-hidden="true"><span style="width: {{ $share }}%"></span></div>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    @if ($doiReferrers !== null)
        @include('glance::partials.doi-referrers')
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
