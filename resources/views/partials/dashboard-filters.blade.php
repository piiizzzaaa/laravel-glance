@php($filterContext = $pageParameters + $pageContext + $filters->comparisonQuery())
@php($scopeQuery = array_intersect_key($filters->query(), ['group' => true, 'geo' => true]))
<div class="filter-stack">
    @unless ($onEvents)
    <section class="filter-section" id="group-filter" aria-labelledby="group-filter-heading">
        <h3 id="group-filter-heading">{{ $locale->text('route_group') }}</h3>
        <div class="filter-presets">
            <a data-filter-link href="{{ route($pageRoute, $filterContext + array_diff_key($filters->query(), ['group' => true])) }}"
                @if ($filters->group === null) aria-current="true" @endif>{{ $locale->text('all_routes') }}</a>
            @foreach ($groupLabels as $group => $label)
                <a data-filter-link href="{{ route($pageRoute, $filterContext + ['group' => $group] + $filters->query()) }}"
                    @if ($filters->group === (string) $group) aria-current="true" @endif>{{ $locale->label($label) }}</a>
            @endforeach
        </div>
    </section>
    @endunless
    <section class="filter-section" id="range-filter" aria-labelledby="range-heading">
        <h3 id="range-heading">{{ $locale->text('time_range') }}</h3>
        <div class="filter-presets">
            @foreach ($filters::PRESETS as $preset)
                <a data-filter-link href="{{ route($pageRoute, $filterContext + ['period' => $preset] + $scopeQuery) }}"
                    @if ($filters->period === $preset) aria-current="true" @endif>{{ $locale->text('period_'.$preset) }}</a>
            @endforeach
        </div>
        <div class="period-step">
            @foreach ([-1 => 'previous_period', 1 => 'next_period'] as $step => $label)
                @if ($step === 1)
                    <span>{{ $hourlyWindow ? $locale->range(...$filters->displayedHourRange(), withTime: true) : $locale->range($filters->from, $filters->through) }}</span>
                @endif
                @if ($query = $filters->adjacent($step))
                    <a data-filter-link href="{{ route($pageRoute, $filterContext + $query) }}" aria-label="{{ $locale->text($label) }}">{{ $step === -1 ? '‹' : '›' }}</a>
                @else
                    <span class="period-disabled" aria-hidden="true">{{ $step === -1 ? '‹' : '›' }}</span>
                @endif
            @endforeach
        </div>
        <form class="trend-filter" data-filter-form action="{{ route($pageRoute, $pageParameters) }}" method="get">
            @foreach ($pageContext + $filters->comparisonQuery() + $scopeQuery as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <input type="hidden" name="period" value="custom" data-filter-value>
            @php($maximumDate = now()->toDateString())
            <div class="filter-dates">
                <label>{{ $locale->text('range_from') }}
                    <input type="date" name="from" value="{{ ($hourlyWindow ? $filters->hourRange()[0] : $filters->from)->toDateString() }}" min="1000-01-01" max="{{ $maximumDate }}" required>
                </label>
                <label>{{ $locale->text('range_to') }}
                    <input type="date" name="to" value="{{ $filters->through->toDateString() }}" min="1000-01-01" max="{{ $maximumDate }}" required>
                </label>
                @include('glance::partials.filter-countdown')
            </div>
            <p class="filter-range-error" data-filter-date-error role="status" hidden>{{ $locale->text('invalid_range') }}</p>
            <noscript><button type="submit">{{ $locale->text('apply') }}</button></noscript>
        </form>
    </section>
    @if ($showComparison)
        @include('glance::partials.comparison-filter')
    @endif
    @if ($showGeoFilter)
        @include('glance::partials.geography-filter')
    @endif
</div>
