<?php

namespace Piiizzzaaa\Glance\Counters;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Piiizzzaaa\Glance\GlanceDatabase;

final class Retention
{
    private const DAILY_TABLES = [
        'glance_page_views',
        'glance_page_view_hours',
        'glance_page_view_performance',
        'glance_page_view_dimensions',
        'glance_page_view_route_dimensions',
        'glance_page_view_targets',
        'glance_page_view_query_values',
        'glance_events',
        'glance_event_measurements',
    ];

    private const BATCH_TABLES = ['glance_page_view_batches', 'glance_event_batches'];

    /** @return list<string> */
    public static function tables(): array
    {
        return [...self::DAILY_TABLES, 'glance_page_titles', ...self::BATCH_TABLES, 'glance_health'];
    }

    public function firstDay(): CarbonImmutable
    {
        return now()->toImmutable()->startOfDay()->subDays(max(1, (int) config('glance.retention_days', 90)) - 1);
    }

    public function receiptCutoff(): int
    {
        return now()->toImmutable()->utc()->subDays(90)->timestamp;
    }

    /** @return array<string, Builder> */
    public function expired(): array
    {
        $day = $this->firstDay();
        $queries = [];

        foreach (self::DAILY_TABLES as $table) {
            $queries[$table] = GlanceDatabase::connection()->table($table)->where('day', '<', $day->toDateString());
        }

        $queries['glance_page_titles'] = GlanceDatabase::connection()->table('glance_page_titles')->where('observed_at', '<', $day->getTimestampMs());

        foreach (self::BATCH_TABLES as $table) {
            $queries[$table] = GlanceDatabase::connection()->table($table)->where('claimed_at', '<', $this->receiptCutoff());
        }

        return $queries;
    }
}
