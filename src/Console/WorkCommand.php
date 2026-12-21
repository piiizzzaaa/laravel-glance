<?php

namespace Piiizzzaaa\Glance\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\Counters\WorkerTelemetry;
use Throwable;
use Piiizzzaaa\Glance\GlanceDatabase;

final class WorkCommand extends Command
{
    protected $signature = 'glance:work {--watch : Check for buffered counts every five seconds}';

    protected $description = 'Persist buffered Glance counts';

    public function handle(CounterBuffer $buffer, CounterStore $store, WorkerTelemetry $telemetry): int
    {
        $watch = $this->option('watch');

        do {
            $healthy = true;
            foreach ([CounterBuffer::PAGE_VIEWS, CounterBuffer::EVENTS] as $scope) {
                try {
                    $batch = $buffer->claim($scope);

                    if ($batch !== null) {
                        try {
                            $store->store($scope, $batch['id'], $batch['counts'], $batch['claimedAt']);
                        } catch (Throwable $exception) {
                            // A failed commit can leave an open SQLite transaction on this worker's connection.
                            DB::purge(GlanceDatabase::connectionName());

                            throw $exception;
                        }

                        $buffer->acknowledge($scope, $batch['id']);
                    }
                } catch (Throwable $exception) {
                    if (! $watch) {
                        $telemetry->publish(false, false);
                        throw $exception;
                    }

                    $healthy = false;
                    Redis::purge(config('glance.redis_connection', 'default'));
                    report($exception);
                    $this->warn("Glance could not persist {$scope}. Retrying in five seconds.");
                }
            }

            $telemetry->publish($watch, $healthy);

            if ($watch) {
                sleep(5);
            }
        } while ($watch);

        return self::SUCCESS;
    }
}
