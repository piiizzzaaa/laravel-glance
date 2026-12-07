<?php

namespace Piiizzzaaa\Glance\Http;

use Carbon\CarbonImmutable;

final class DashboardPeriodChart
{
    public static function unit(DashboardFilters $filters, bool $hourly = true): string
    {
        $days = $filters->from->diffInDays($filters->through);

        return match (true) {
            $filters->period === 'day', $filters->period === 'custom' && $filters->from->isSameDay($filters->through) => $hourly ? 'hour' : 'day',
            $filters->period === 'week' => 'day',
            $filters->period === 'month' => 'week',
            $filters->period === 'year' => 'month',
            $days < 15 => 'day',
            $days < 92 => 'week',
            $days <= 730 => 'month',
            default => 'year',
        };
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
                $label = $start->max($from)->toDateString();
                $bars[$key] = [
                    'label' => $locale->date($label, match ($unit) {
                        'month' => $from->year === $through->year ? 'MMM' : 'MMM YY',
                        'year' => 'YYYY',
                        default => 'D MMM',
                    }),
                    'value' => 0,
                ];
            }
            $bars[$key]['value'] += $counts[$day->toDateString()] ?? 0;
        }

        return array_values($bars);
    }
}
