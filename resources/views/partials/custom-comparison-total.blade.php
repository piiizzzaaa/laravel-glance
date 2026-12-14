@if ($filters->customComparison !== null && $current !== null)
    @php([$comparisonFrom, $comparisonTo] = $filters->customComparison)
    <p class="report-context">
        {{ $locale->text('comparison_period') }} · {{ $locale->date($comparisonFrom->toDateString(), 'L') }}@if (! $comparisonFrom->isSameDay($comparisonTo)) – {{ $locale->date($comparisonTo->toDateString(), 'L') }}@endif
        · <strong>{{ $previous === null ? $locale->text('comparison_no_data') : $locale->number($previous) }}</strong>
    </p>
@endif
