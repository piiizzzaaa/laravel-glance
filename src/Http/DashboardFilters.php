<?php

namespace Piiizzzaaa\Glance\Http;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Piiizzzaaa\Glance\PageViews\Geography;

final class DashboardFilters
{
    private const DAYS = ['day' => 1, 'week' => 7, 'month' => 30, 'year' => 365];

    public const PRESETS = ['day', 'week', 'month', 'year'];

    /**
     * @param  array<string, string>  $periodQuery
     * @param  array{CarbonImmutable, CarbonImmutable}|null  $customComparison
     */
    private function __construct(
        public readonly string $period,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $through,
        public readonly ?string $group,
        public readonly ?string $geography,
        public readonly bool $invalidRange,
        public readonly bool $invalidComparison,
        public readonly ?array $customComparison,
        private readonly array $periodQuery,
        private readonly ?CarbonImmutable $hourThrough,
        private readonly CarbonImmutable $today,
    ) {}

    /** @param array<string, list<string>> $groups */
    public static function fromRequest(Request $request, array $groups, bool $withGeography = false): self
    {
        $now = now()->toImmutable();
        $today = $now->startOfDay();
        $period = $request->query('period');
        $group = $request->query('group');
        $group = is_string($group) && isset($groups[$group]) ? $group : null;
        $geo = $request->query('geo');
        $geo = $withGeography && Geography::enabled() && is_string($geo)
            && (preg_match('/^[A-Z]{2}$/D', $geo) || $geo === 'unknown' || in_array($geo, Geography::REGIONS, true))
            ? $geo : null;
        $invalid = false;
        $compareFrom = $request->query('compare_from');
        $compareTo = $request->query('compare_to');
        $comparisonRequested = ! in_array($compareFrom, [null, ''], true) || ! in_array($compareTo, [null, ''], true);
        $comparisonStart = self::parseDate($compareFrom, $today);
        $comparisonEnd = self::parseDate($compareTo, $today);
        $customComparison = $comparisonStart !== null && $comparisonEnd !== null && $comparisonStart <= $comparisonEnd
            ? [$comparisonStart, $comparisonEnd] : null;
        $invalidComparison = $comparisonRequested && $customComparison === null;

        if ($period === 'custom') {
            $from = self::parseDate($request->query('from'), $today);
            $through = self::parseDate($request->query('to'), $today);

            if ($from !== null && $through !== null && $from <= $through) {
                return new self('custom', $from, $through, $group, $geo, false, $invalidComparison, $customComparison, [
                    'period' => 'custom', 'from' => $from->toDateString(), 'to' => $through->toDateString(),
                ], null, $today);
            }

            $invalid = true;
        }

        $period = in_array($period, self::PRESETS, true) ? $period : 'week';
        $date = self::parseDate($request->query('date'), $today) ?? $today;
        $from = $date->subDays(self::DAYS[$period] - 1)->max($today->setDate(1000, 1, 1));
        $query = ['period' => $period, 'date' => $date->toDateString()];
        $hourThrough = null;
        if ($period === 'day') {
            $hour = $request->query('hour');
            if ($date < $today && is_string($hour) && preg_match('/^(?:[0-9]|1[0-9]|2[0-3])$/D', $hour)) {
                $query['hour'] = $hour;
                $hourThrough = $date->setHour((int) $hour);
            } else {
                $hourThrough = $date->isSameDay($today) ? $now->startOfHour() : $date->setHour(23);
            }
        }

        return new self($period, $from, $date, $group, $geo, $invalid, $invalidComparison, $customComparison,
            $query, $hourThrough, $today);
    }

    /** @return array{CarbonImmutable, CarbonImmutable}|null */
    public function hourRange(): ?array
    {
        return $this->hourThrough === null ? null : [$this->hourThrough->subUTCHours(23), $this->hourThrough];
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    public function displayedHourRange(): array
    {
        [$from, $through] = $this->hourRange();

        return [$from, $through->endOfHour()->min(now()->toImmutable())];
    }

    /** @return array{CarbonImmutable, CarbonImmutable}|null */
    public function hourComparison(): ?array
    {
        $range = $this->hourRange();

        return $range === null ? null : [$range[0]->subUTCHours(24), $range[1]->subUTCHours(24)];
    }

    private static function parseDate(mixed $value, CarbonImmutable $today): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
            || (int) $parts[1] < 1000 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        $date = CarbonImmutable::parse($value, $today->timezone);

        return $date <= $today ? $date : null;
    }

    /** @return array<string, string> */
    public function query(): array
    {
        $query = $this->periodQuery + $this->comparisonQuery();

        return $query + array_filter(['group' => $this->group, 'geo' => $this->geography], static fn ($value) => $value !== null);
    }

    /** @return array<string, string> */
    public function comparisonQuery(): array
    {
        return $this->customComparison === null ? [] : [
            'compare_from' => $this->customComparison[0]->toDateString(),
            'compare_to' => $this->customComparison[1]->toDateString(),
        ];
    }

    /** @return array{CarbonImmutable, CarbonImmutable}|null */
    public function comparison(): ?array
    {
        if ($this->customComparison !== null) {
            return $this->customComparison;
        }

        $previousEnd = $this->from->subDay();
        $previousStart = $previousEnd->subDays((int) $this->from->diffInDays($this->through));

        return $previousStart->year < 1000 ? null : [$previousStart, $previousEnd];
    }

    /** @return array{CarbonImmutable, CarbonImmutable}|null */
    public function coveredComparison(?CarbonImmutable $firstRecorded): ?array
    {
        $comparison = $this->comparison();

        return $comparison !== null && $firstRecorded !== null
            && $firstRecorded <= $comparison[0] && $firstRecorded <= $this->from ? $comparison : null;
    }

    /** @return array<string, string>|null */
    public function adjacent(int $direction): ?array
    {
        if ($direction > 0 && $this->through >= $this->today) {
            return null;
        }

        $length = (int) $this->from->diffInDays($this->through) + 1;
        $date = $direction < 0 ? $this->from->subDay() : $this->through->addDays($length)->min($this->today);

        if ($this->period === 'custom') {
            $from = $direction < 0 ? $date->subDays($length - 1) : $this->through->addDay();

            return $from->year < 1000 ? null : ['from' => $from->toDateString(), 'to' => $date->toDateString()] + $this->query();
        }

        if ($date->year < 1000) {
            return null;
        }

        $query = ['date' => $date->toDateString()];
        if ($this->hourThrough !== null && $date < $this->today) {
            $query['hour'] = (string) $this->hourThrough->hour;
        }

        return $query + array_diff_key($this->query(), ['hour' => true]);
    }
}
