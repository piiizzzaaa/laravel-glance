<?php

namespace Piiizzzaaa\Glance\Counters;

use Throwable;

final class WorkerTelemetry
{
    private ?int $sampledAt = null;

    private ?int $cpuUsed = null;

    private ?bool $healthy = null;

    public function __construct(private readonly CounterBuffer $buffer) {}

    public function publish(bool $watching, bool $healthy): void
    {
        $time = hrtime(true);
        if ($this->sampledAt !== null && $this->healthy === $healthy && $time - $this->sampledAt < 15_000_000_000) {
            return;
        }

        $cpu = $this->cpuMicroseconds();
        $cpuPercent = $cpu === null || $this->cpuUsed === null || $this->sampledAt === null
            ? null
            : round(100_000 * ($cpu - $this->cpuUsed) / max(1, $time - $this->sampledAt), 2);

        $this->sampledAt = $time;
        $this->cpuUsed = $cpu;
        $this->healthy = $healthy;

        try {
            $this->buffer->publishWorkerSnapshot([
                'checked_at' => now()->timestamp,
                'watching' => $watching,
                'healthy' => $healthy,
                'php_bytes' => memory_get_usage(true),
                'rss_bytes' => $this->residentBytes(),
                'cpu_percent' => $cpuPercent,
            ]);
        } catch (Throwable) {
            // Health telemetry must not interrupt batch processing.
        }
    }

    private function cpuMicroseconds(): ?int
    {
        $usage = function_exists('getrusage') ? getrusage() : false;

        if ($usage === false) {
            return null;
        }

        return ($usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec']) * 1_000_000
            + $usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec'];
    }

    private function residentBytes(): ?int
    {
        $status = @file_get_contents('/proc/self/status');

        return $status !== false && preg_match('/^VmRSS:\s+(\d+) kB$/m', $status, $match)
            ? (int) $match[1] * 1024
            : null;
    }
}
