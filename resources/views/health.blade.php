@extends('glance::layouts.dashboard', ['currentPage' => 'health'])

@php
    $formatDate = static fn (?int $timestamp): string => $timestamp === null ? '—'
        : $locale->date($checkedAt->setTimestamp($timestamp)->toIso8601String(), 'L LT');
    $quantity = static fn (?int $value): string => $value === null ? '—' : $locale->number($value);
@endphp

@section('content')
    <div class="health-grid">
        <section aria-labelledby="health-worker">
            <div class="health-heading">
                <h2 id="health-worker">{{ $locale->text('health_worker') }}</h2>
                <span @class(['health-state', 'health-state--ok' => in_array($workerStatus, ['running', 'one_shot'], true)])>
                    {{ $locale->text('health_worker_'.$workerStatus) }}
                </span>
            </div>
            <dl>
                <div><dt>{{ $locale->text('health_heartbeat') }}</dt><dd>{{ $formatDate($worker['checked_at'] ?? null) }}</dd></div>
                <div><dt>{{ $locale->text('health_rss') }}</dt><dd>{{ $locale->bytes($worker['rss_bytes'] ?? null) }}</dd></div>
                <div><dt>{{ $locale->text('health_php_ram') }}</dt><dd>{{ $locale->bytes($worker['php_bytes'] ?? null) }}</dd></div>
                <div><dt>{{ $locale->text('health_cpu') }}</dt><dd>{{ isset($worker['cpu_percent']) ? $locale->number($worker['cpu_percent'], 2).' %' : '—' }}</dd></div>
            </dl>
            <p class="report-context">{{ $locale->text('health_worker_scope') }}</p>
        </section>

        <section aria-labelledby="health-redis">
            <div class="health-heading">
                <h2 id="health-redis">Redis</h2>
                <span @class(['health-state', 'health-state--ok' => $redis !== null])>
                    {{ $locale->text($redis === null ? 'health_unavailable' : 'health_connected') }}
                </span>
            </div>
            <dl>
                <div><dt>{{ $locale->text('health_redis_bytes') }}</dt><dd>{{ ($redis['partial'] ?? false) && isset($redis['bytes']) ? '≥ ' : '' }}{{ $locale->bytes($redis['bytes'] ?? null) }}</dd></div>
                <div><dt>{{ $locale->text('health_redis_cache') }}</dt><dd>{{ ($redis['partial'] ?? false) && isset($redis['temporary_bytes']) ? '≥ ' : '' }}{{ $locale->bytes($redis['temporary_bytes'] ?? null) }}</dd></div>
                <div><dt>{{ $locale->text('health_pending') }}</dt><dd>{{ $quantity($redis['pending'] ?? null) }}</dd></div>
                <div><dt>{{ $locale->text('health_processing') }}</dt><dd>{{ $quantity($redis['processing'] ?? null) }}</dd></div>
            </dl>
            <p class="report-context">{{ $locale->text('health_redis_scope') }}</p>
            @if (($redis['partial'] ?? false) && isset($redis['bytes']))
                <p class="report-context">{{ $locale->text('health_redis_partial') }}</p>
            @endif
        </section>

        <section aria-labelledby="health-database">
            <div class="health-heading">
                <h2 id="health-database">{{ $locale->text('health_database') }}</h2>
                <span @class(['health-state', 'health-state--ok' => $database !== null && count($database['tables']) === $database['expected_tables']])>
                    {{ $locale->text(match (true) {
                        $database === null => 'health_unavailable',
                        count($database['tables']) < $database['expected_tables'] => 'awaiting_migration',
                        default => 'health_connected',
                    }) }}
                </span>
            </div>
            <dl>
                <div><dt>{{ $locale->text('health_db_bytes') }}</dt><dd>{{ $locale->bytes($database['bytes'] ?? null) }}</dd></div>
                <div><dt>{{ $locale->text('health_tables') }}</dt><dd>{{ $database === null ? '—' : count($database['tables']).' / '.$database['expected_tables'] }}</dd></div>
                <div><dt>{{ $locale->text('health_last_batch') }}</dt><dd>{{ $formatDate($database['latest_batch'] ?? null) }}</dd></div>
            </dl>
            <p class="report-context">{{ $locale->text('health_database_scope') }}</p>
        </section>

        <section aria-labelledby="health-maintenance">
            <div class="health-heading">
                <h2 id="health-maintenance">{{ $locale->text('health_maintenance') }}</h2>
            </div>
            <dl>
                <div><dt>{{ $locale->text('health_last_prune') }}</dt><dd>{{ isset($database['last_prune']) ? $formatDate((int) $database['last_prune']->completed_at) : $locale->text(($database['prune_available'] ?? false) ? 'health_prune_unseen' : 'health_unavailable') }}</dd></div>
                <div><dt>{{ $locale->text('health_deleted') }}</dt><dd>{{ isset($database['last_prune']) ? $locale->number((int) $database['last_prune']->deleted_rows) : '—' }}</dd></div>
                <div><dt>{{ $locale->text('health_retention') }}</dt><dd>{{ $locale->text('health_days', ['count' => $locale->number($retentionDays)]) }}</dd></div>
                <div><dt>{{ $locale->text('health_recording') }}</dt><dd>{{ $locale->text(config('glance.enabled') ? 'enabled' : 'disabled') }}</dd></div>
                <div><dt>{{ $locale->text('health_version') }}</dt><dd>{{ $version ?? '—' }}</dd></div>
            </dl>
        </section>
    </div>
@endsection
