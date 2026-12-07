<?php

namespace Piiizzzaaa\Glance\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Throwable;

final class WorkCommand extends Command
{
    protected $signature = 'glance:work {--watch : Check for buffered counts every five seconds}';

    protected $description = 'Persist buffered Glance counts';

    public function handle(CounterBuffer $buffer, CounterStore $store): int
    {
        $watch = $this->option('watch');

        do {
            foreach ([CounterBuffer::PAGE_VIEWS, CounterBuffer::EVENTS] as $scope) {
                try {
                    $batch = $buffer->claim($scope);

                    if ($batch !== null) {
                        $store->store($scope, $batch['id'], $batch['counts'], $batch['claimedAt']);
                        $buffer->acknowledge($scope, $batch['id']);
                    }
                } catch (Throwable $exception) {
                    if (! $watch) {
                        throw $exception;
                    }

                    Redis::purge(config('glance.redis_connection', 'default'));
                    report($exception);
                    $this->warn("Glance could not persist {$scope}. Retrying in five seconds.");
                }
            }

            if ($watch) {
                sleep(5);
            }
        } while ($watch);

        return self::SUCCESS;
    }
}
