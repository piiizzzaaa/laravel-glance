@if ($current !== null && $previous !== null)
    @php
        $direction = match ($current <=> $previous) {
            1 => 'up',
            -1 => 'down',
            default => 'flat',
        };
        $hourlyComparison = ($hourlyWindow ?? false) && $filters->customComparison === null;
        [$comparisonFrom, $comparisonTo] = $hourlyComparison ? $filters->hourComparison() : $filters->comparison();
        $range = $locale->range($comparisonFrom, $hourlyComparison ? $comparisonTo->endOfHour() : $comparisonTo, $hourlyComparison);
        $description = $locale->text('comparison_'.$direction, ['previous' => $previousLabel ?? $locale->number($previous), 'range' => $range]);
        $hasZeroBaseline = (float) $previous === 0.0;
        $isNew = $hasZeroBaseline && $current > 0;
        if ($isNew) {
            $change = $locale->text('comparison_new');
        } else {
            $percent = $hasZeroBaseline ? 0 : 100 * abs($current - $previous) / $previous;
            $sign = match ($direction) {
                'up' => '+',
                'down' => '−',
                default => '',
            };
            $change = $percent > 0 && $percent < 0.1
                ? '<'.$locale->number(0.1, 1)
                : $sign.$locale->number($percent, round($percent, 1) === round($percent) ? 0 : 1);
            $change .= "\u{00a0}%";
        }
        $description = $change.' · '.$description;
    @endphp
    <span @class(['metric-trend', 'metric-trend--'.$direction, 'metric-trend--lower-better' => $lowerIsBetter ?? false]) title="{{ $description }}">
        <span aria-hidden="true">{{ ['up' => '↑', 'down' => '↓', 'flat' => '→'][$direction] }} @if ($isNew){{ $change }}@else<span class="metric-trend-percent">{{ $change }}</span>@endif</span>
        <span class="sr-only">{{ $description }}</span>
    </span>
@endif
