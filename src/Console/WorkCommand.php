<?php

namespace Piiizzzaaa\Glance\Console;

use Illuminate\Console\Command;
use Piiizzzaaa\Glance\PageViews\PageViewBuffer;
use Piiizzzaaa\Glance\PageViews\PageViewStore;

final class WorkCommand extends Command
{
    protected $signature = 'glance:work {--watch : Keep checking for new page views every five seconds}';

    protected $description = 'Persist buffered Glance page-view counts';

    public function handle(PageViewBuffer $buffer, PageViewStore $store): int
    {
        $watch = $this->option('watch');

        do {
            $batch = $buffer->claim();

            if ($batch !== null) {
                $store->store($batch['id'], $batch['counts']);
                $buffer->acknowledge($batch['id']);
            }

            if ($watch) {
                sleep(5);
            }
        } while ($watch);

        return self::SUCCESS;
    }
}
