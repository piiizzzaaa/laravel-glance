<?php

namespace Piiizzzaaa\Glance\Counters;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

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
            $queries[$table] = DB::table($table)->where('day', '<', $day->toDateString());
        }

        $queries['glance_page_titles'] = DB::table('glance_page_titles')->where('observed_at', '<', $day->getTimestampMs());

        foreach (['glance_page_view_batches', 'glance_event_batches'] as $table) {
            $queries[$table] = DB::table($table)->where('claimed_at', '<', $this->receiptCutoff());
        }

        return $queries;
    }
}
