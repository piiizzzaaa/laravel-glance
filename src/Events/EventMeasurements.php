<?php

namespace Piiizzzaaa\Glance\Events;

use Carbon\CarbonImmutable;
use Piiizzzaaa\Glance\GlanceDatabase;

final class EventMeasurements
{
    public static function upperBound(int $value): int
    {
        if ($value === 0) {
            return 0;
        }

        $step = 1;

        while (intdiv($value - 1, $step) >= 16) {
            $step *= 2;
        }

        $bucket = intdiv($value - 1, $step) + 1;

        return $bucket > intdiv(PHP_INT_MAX, $step) ? PHP_INT_MAX : $bucket * $step;
    }

    /**
     * @param  array<string, array<string, array{label: string, unit: string, divisor: int, max: int}>>  $definitions
     * @return list<array{label: string, unit: string, divisor: int, max: int, samples: int, median: int|null, p95: int|null}>|null
     */
    public function today(array $definitions): ?array
    {
        $today = now()->toImmutable();

        return $this->between($today, $today, $definitions);
    }

    /**
     * @param  array<string, array<string, array{label: string, unit: string, divisor: int, max: int}>>  $definitions
     * @return list<array{label: string, unit: string, divisor: int, max: int, samples: int, median: int|null, p95: int|null}>|null
     */
    public function between(CarbonImmutable $from, CarbonImmutable $through, array $definitions): ?array
    {
        if (! GlanceDatabase::schema()->hasTable('glance_event_measurements')) {
            return null;
        }

        $samples = GlanceDatabase::connection()->table('glance_event_measurements')
            ->whereBetween('day', [$from->toDateString(), $through->toDateString()])
            ->whereIn('name', array_keys($definitions))
            ->selectRaw('name, measurement, upper_bound, SUM(occurrences) AS occurrences')
            ->groupBy('name', 'measurement', 'upper_bound')
            ->orderBy('upper_bound')
            ->get();

        $histograms = [];

        foreach ($samples as $sample) {
            $histograms[$sample->name][$sample->measurement][$sample->upper_bound] = (int) $sample->occurrences;
        }

        $summary = [];

        foreach ($definitions as $event => $measurements) {
            foreach ($measurements as $name => $definition) {
                $histogram = $histograms[$event][$name] ?? [];
                $sampleCount = array_sum($histogram);
                $summary[] = $definition + [
                    'samples' => $sampleCount,
                    'median' => $this->percentile($histogram, (int) ceil($sampleCount * 0.5)),
                    'p95' => $this->percentile($histogram, (int) ceil($sampleCount * 0.95)),
                ];
            }
        }

        return $summary;
    }

    /**
     * @param  array<int, int>  $histogram
     */
    private function percentile(array $histogram, int $rank): ?int
    {
        foreach ($histogram as $upperBound => $occurrences) {
            $rank -= $occurrences;

            if ($rank <= 0) {
                return $upperBound;
            }
        }

        return null;
    }
}
