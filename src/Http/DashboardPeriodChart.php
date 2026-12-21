<?php

namespace Piiizzzaaa\Glance\Http;

use Carbon\CarbonImmutable;

final class DashboardPeriodChart
{
    public static function unit(DashboardFilters $filters, bool $hourly = true): string
    {
        $days = $filters->from->diffInDays($filters->through);

        return match (true) {
            $days === 0 => $hourly ? 'hour' : 'day',
            $days < 15 => 'day',
            $days < 92 => 'week',
            $days <= 730 => 'month',
            default => 'year',
        };
    }

    public static function hours(array $counts, DashboardLocale $locale): array
    {
        $bars = [];
        $previousDay = null;
        foreach ($counts as $key => $value) {
            $day = substr($key, 0, 10);
            $time = substr($key, 11).':00';
            $startsDay = $day !== $previousDay;
            $bars[] = [
                'label' => $time,
                'caption' => $startsDay ? $locale->date($day) : null,
                'detail' => $locale->date($day, 'L').' · '.$time,
                'value' => $value,
            ];
            $previousDay = $day;
        }

        return $bars;
    }

    public static function bars(CarbonImmutable $from, CarbonImmutable $through, string $unit, array $counts, DashboardLocale $locale): array
    {
        $bars = [];
        for ($day = $from; $day <= $through; $day = $day->addDay()) {
            $start = match ($unit) {
                'week' => $day->startOfWeek(CarbonImmutable::MONDAY),
                'month' => $day->startOfMonth(),
                'year' => $day->startOfYear(),
                default => $day,
            };
            $key = $start->toDateString();
            if (! isset($bars[$key])) {
                $first = $start->max($from);
                $last = match ($unit) {
                    'week' => $start->addDays(6),
                    'month' => $start->endOfMonth()->startOfDay(),
                    'year' => $start->endOfYear()->startOfDay(),
                    default => $start,
                };
                $last = $last->min($through);
                $firstDate = $first->toDateString();
                $lastDate = $last->toDateString();
                $short = $locale->date($firstDate);
                $bars[$key] = [
                    'label' => match ($unit) {
                        'week' => $firstDate === $lastDate ? $short : $locale->date($firstDate, $first->isSameMonth($last) ? 'D' : 'D MMM').'–'.$locale->date($lastDate),
                        'month' => $locale->date($firstDate, $from->year === $through->year ? 'MMM' : 'MMM YY'),
                        'year' => $locale->date($firstDate, 'YYYY'),
                        default => $short,
                    },
                    'detail' => $locale->range($first, $last),
                    'value' => 0,
                ];
            }
            $bars[$key]['value'] += $counts[$day->toDateString()] ?? 0;
        }

        return array_values($bars);
    }
}
