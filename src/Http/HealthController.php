<?php

namespace Piiizzzaaa\Glance\Http;

use Composer\InstalledVersions;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\Counters\Retention;
use Piiizzzaaa\Glance\PageViews\PageViewDimensions;
use Piiizzzaaa\Glance\PageViews\RouteGroups;
use Throwable;

final class HealthController
{
    public function __invoke(
        Request $request,
        DashboardLocale $locale,
        RouteGroups $routeGroups,
        PageViewDimensions $dimensions,
        CounterBuffer $buffer,
        CounterStore $counters,
        Retention $retention,
    ): View {
        abort_unless(config('glance.preview_enabled'), 404);
        $locale->useRequest($request);
        $groups = $routeGroups->patterns();
        $redis = null;
        $database = null;

        try {
            $redis = $buffer->health();
        } catch (Throwable) {
            // Present the Redis error while keeping the other checks available.
        }
        try {
            $connection = DB::connection();
            $schema = $connection->getSchemaBuilder();
            $prefix = $connection->getTablePrefix();
            $tables = array_keys($retention->expired());
            $tables[] = 'glance_health';
            $tableSizes = array_intersect_key(
                array_column($schema->getTables($schema->getCurrentSchemaName()), 'size', 'name'),
                array_fill_keys(array_map(fn (string $table): string => $prefix.$table, $tables), true),
            );
            $database = [
                'tables' => $tableSizes,
                'expected_tables' => count($tables),
                'bytes' => $tableSizes === [] || in_array(null, $tableSizes, true) ? null : array_sum($tableSizes),
                'latest_batch' => $counters->latestProcessedAt(includeEvents: true)?->timestamp,
                'prune_available' => array_key_exists($prefix.'glance_health', $tableSizes),
                'last_prune' => array_key_exists($prefix.'glance_health', $tableSizes)
                    ? $connection->table('glance_health')->where('name', 'prune')->first()
                    : null,
            ];
        } catch (Throwable) {
            // A failed SQL check should not hide Redis or the worker heartbeat.
        }

        $worker = $redis['worker'] ?? null;
        $workerStatus = match (true) {
            $redis === null => 'unavailable',
            $worker === null => 'unseen',
            $worker['watching'] && now()->timestamp - $worker['checked_at'] > 45 => 'stale',
            ! $worker['healthy'] => 'retrying',
            $worker['watching'] => 'running',
            default => 'one_shot',
        };

        return view('glance::health', [
            'locale' => $locale,
            'filters' => DashboardFilters::fromRequest($request, $groups),
            'groupLabels' => $routeGroups->labels($groups),
            'dimensionLabels' => $dimensions->dashboardLabels(),
            'liveEnabled' => CounterBuffer::liveEnabled(),
            'version' => InstalledVersions::getPrettyVersion('piiizzzaaa/laravel-glance'),
            'redis' => $redis,
            'database' => $database,
            'worker' => $worker,
            'workerStatus' => $workerStatus,
            'retentionDays' => max(1, (int) config('glance.retention_days', 90)),
            'checkedAt' => now()->toImmutable(),
        ]);
    }
}
