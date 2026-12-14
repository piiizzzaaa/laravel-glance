@extends('glance::layouts.dashboard', ['currentPage' => 'routes'])

@section('tools')
    <section class="filter-section route-tools" id="route-tools" aria-labelledby="route-search-label">
        <form class="trend-filter" data-filter-form action="{{ route('glance.routes') }}" method="get">
            @foreach ($filters->query() as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <div class="filter-input-label">
                <label id="route-search-label" for="route-search">{{ $locale->text('search_routes') }}</label>
                @include('glance::partials.filter-countdown')
            </div>
            <input id="route-search" name="q" type="search" value="{{ $search }}">
            <noscript><button type="submit">{{ $locale->text('search') }}</button></noscript>
        </form>
    </section>
@endsection

@section('content')
    <section aria-labelledby="route-directory">
        <h2 id="route-directory">{{ $locale->text('eligible_routes') }}</h2>
        @if ($search !== '')
            <p>{{ $locale->text('search') }} <strong>{{ $search }}</strong></p>
        @endif
        @unless ($hasCounts)
            <p>{{ $locale->text('awaiting_migration') }}</p>
        @endunless
        @if ($performance !== [] && $performanceComparison !== null)
            @php([$comparisonFrom, $comparisonTo] = $performanceComparison)
            <p class="report-context route-tree-comparison">
                {{ $locale->text('comparison_period') }} ·
                <time datetime="{{ $comparisonFrom->toDateString() }}">{{ $locale->date($comparisonFrom->toDateString(), 'L') }}</time>@if (! $comparisonFrom->isSameDay($comparisonTo)) – <time datetime="{{ $comparisonTo->toDateString() }}">{{ $locale->date($comparisonTo->toDateString(), 'L') }}</time>@endif
                @unless ($hasComparablePerformance) · {{ $locale->text('route_performance_comparison_empty') }} @endunless
            </p>
        @endif

        @if ($entries === [])
            <p>{{ $locale->text('no_matching_routes') }}</p>
        @else
            <div class="route-tree-panel">
                <div class="route-tree-header" aria-hidden="true">
                    <span>{{ $locale->text('route_path') }}</span>
                    <span class="route-tree-stats">
                        <span class="route-tree-count">{{ $locale->text('page_views') }}</span>
                        <span class="route-tree-performance">
                            <span>{{ $locale->text('route_avg_time') }}</span>
                            <span>{{ $locale->text('route_avg_size') }}</span>
                        </span>
                    </span>
                </div>
                @include('glance::partials.route-tree', ['node' => $tree, 'depth' => 0])
            </div>
            <p class="report-context route-tree-performance-note">{{ $locale->text('route_performance_scope') }}</p>
        @endif
    </section>
    @if ($queryValues !== [])
        <section aria-labelledby="recorded-query-values">
            <h2 id="recorded-query-values">{{ $locale->text('recorded_query_values') }}</h2>
            <div class="table-scroll">
                <table class="route-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ $locale->text('route_name') }}</th>
                            <th scope="col">{{ $locale->text('route_path') }}</th>
                            <th scope="col">{{ $locale->text('query_parameter') }}</th>
                            <th scope="col">{{ $locale->text('query_value') }}</th>
                            <th scope="col">{{ $locale->text('page_views') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($queryValues as $item)
                            <tr>
                                <th scope="row"><code>{{ $item->route }}</code></th>
                                <td><code>{{ $item->path === '' ? '—' : $item->path }}</code></td>
                                <td><code>{{ $item->parameter }}</code></td>
                                <td><code>{{ $item->value }}</code></td>
                                <td>{{ $locale->number((int) $item->views) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
@endsection
