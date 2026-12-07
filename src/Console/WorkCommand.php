<?php

namespace Piiizzzaaa\Glance\Console;

use Illuminate\Console\Command;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;

final class WorkCommand extends Command
{
    protected $signature = 'glance:work {--watch : Check for buffered counts every five seconds}';

    protected $description = 'Persist buffered Glance counts';

    public function handle(CounterBuffer $buffer, CounterStore $store): int
    {
        $watch = $this->option('watch');

        do {
            foreach ([CounterBuffer::PAGE_VIEWS, CounterBuffer::EVENTS] as $scope) {
                $batch = $buffer->claim($scope);

                if ($batch !== null) {
                    $store->store($scope, $batch['id'], $batch['counts']);
                    $buffer->acknowledge($scope, $batch['id']);
                }
            }

            if ($watch) {
                sleep(5);
            }
        } while ($watch);

        return self::SUCCESS;
    }
}
