<?php

namespace Piiizzzaaa\Glance\Http;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;

final class DashboardFilters
{
    public const PRESETS = ['day', 'week', 'month', 'year'];

    /**
     * @param  array<string, string>  $periodQuery
     */
    private function __construct(
        public readonly string $period,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $through,
        public readonly ?string $group,
        public readonly bool $invalidRange,
        private readonly array $periodQuery,
        private readonly CarbonImmutable $periodEnd,
        private readonly CarbonImmutable $today,
    ) {}

    /** @param array<string, list<string>> $groups */
    public static function fromRequest(Request $request, array $groups): self
    {
        $today = now()->toImmutable()->startOfDay();
        $period = $request->query('period');
        $group = $request->query('group');
        $group = is_string($group) && isset($groups[$group]) ? $group : null;
        $invalid = false;

        if ($period === 'custom') {
            $from = self::parseDate($request->query('from'), $today);
            $through = self::parseDate($request->query('to'), $today);

            if ($from !== null && $through !== null && $from <= $through) {
                return new self('custom', $from, $through, $group, false, [
                    'period' => 'custom', 'from' => $from->toDateString(), 'to' => $through->toDateString(),
                ], $through, $today);
            }

            $invalid = true;
        }

        $period = in_array($period, self::PRESETS, true) ? $period : 'week';
        $date = self::parseDate($request->query('date'), $today) ?? $today;
        [$from, $end] = match ($period) {
            'day' => [$date, $date],
            'week' => [$date->startOfWeek(CarbonInterface::MONDAY), $date->endOfWeek(CarbonInterface::SUNDAY)->startOfDay()],
            'month' => [$date->startOfMonth(), $date->endOfMonth()->startOfDay()],
            'year' => [$date->startOfYear(), $date->endOfYear()->startOfDay()],
        };

        return new self($period, $from, $end->min($today), $group, $invalid, [
            'period' => $period, 'date' => $date->toDateString(),
        ], $end, $today);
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
        return $this->group === null ? $this->periodQuery : $this->periodQuery + ['group' => $this->group];
    }

    /** @return array<string, string>|null */
    public function adjacent(int $direction): ?array
    {
        if ($direction > 0 && $this->periodEnd >= $this->today) {
            return null;
        }

        $date = $direction < 0 ? $this->from->subDay() : $this->periodEnd->addDay();

        if ($this->period === 'custom') {
            $length = (int) $this->from->diffInDays($this->periodEnd);
            $from = $direction < 0 ? $date->subDays($length) : $date;
            $to = $direction < 0 ? $date : $date->addDays($length)->min($this->today);

            return $from->year < 1000 ? null : ['from' => $from->toDateString(), 'to' => $to->toDateString()] + $this->query();
        }

        if ($date->year < 1000) {
            return null;
        }

        return ['date' => $date->toDateString()] + $this->query();
    }

    public function bucketFormat(): string
    {
        $days = $this->from->diffInDays($this->through);

        return match (true) {
            $days > 730 => 'Y',
            $this->period === 'year', $days >= 45 => 'Y-m',
            default => 'Y-m-d',
        };
    }
}
