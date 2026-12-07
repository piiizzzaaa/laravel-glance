<?php

namespace Piiizzzaaa\Glance\Console;

use Illuminate\Console\Command;
use Piiizzzaaa\Glance\GlanceServiceProvider;

final class InstallCommand extends Command
{
    protected $signature = 'glance:install';

    protected $description = 'Publish the Laravel Glance configuration';

    public function handle(): int
    {
        return $this->call('vendor:publish', [
            '--provider' => GlanceServiceProvider::class,
            '--tag' => 'glance-config',
        ]);
    }
}
