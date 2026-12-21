@php
    $baseQuery = array_diff_key($filters->query(), array_fill_keys(['compare_from', 'compare_to'], true));
    $hourlyComparison = ($hourlyWindow ?? false) && $filters->customComparison === null;
    $comparison = $hourlyComparison ? $filters->hourComparison() : $filters->comparison();
@endphp
<details class="filter-section comparison-filter" @if ($filters->customComparison !== null || $filters->invalidComparison) open @endif>
    <summary>{{ $locale->text('comparison_period') }}</summary>
    <form class="trend-filter" data-filter-form action="{{ route($pageRoute, $pageParameters) }}" method="get">
        @foreach ($pageContext + $baseQuery as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <div class="filter-dates">
            <label>{{ $locale->text('range_from') }}
                <input type="date" name="compare_from" value="{{ $comparison[0]?->toDateString() ?? '' }}" min="1000-01-01" max="{{ $maximumDate }}" required>
            </label>
            <label>{{ $locale->text('range_to') }}
                <input type="date" name="compare_to" value="{{ $comparison[1]?->toDateString() ?? '' }}" min="1000-01-01" max="{{ $maximumDate }}" required>
            </label>
            @include('glance::partials.filter-countdown')
        </div>
        <p class="filter-range-error" data-filter-date-error role="status" hidden>{{ $locale->text('invalid_range') }}</p>
        <noscript><button type="submit">{{ $locale->text('apply') }}</button></noscript>
    </form>
    @if ($filters->customComparison !== null)
        <a data-filter-link href="{{ route($pageRoute, $pageParameters + $pageContext + $baseQuery) }}">{{ $locale->text('comparison_reset') }}</a>
    @endif
</details>
