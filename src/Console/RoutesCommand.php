<?php

namespace Piiizzzaaa\Glance\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Router;
use Piiizzzaaa\Glance\Http\RecordPageView;
use Piiizzzaaa\Glance\PageViews\PageViewPolicy;
use Piiizzzaaa\Glance\PageViews\RouteGroups;

final class RoutesCommand extends Command
{
    protected $signature = 'glance:routes';

    protected $description = 'Show which routes are eligible for Glance page-view collection';

    public function handle(Router $router, PageViewPolicy $policy, RouteGroups $routeGroups): int
    {
        $this->laravel->make(Kernel::class);

        $groups = $routeGroups->patterns();
        $labels = $routeGroups->labels($groups);
        $hasIncludes = $policy->hasIncludeRules();
        $rows = [];

        foreach ($router->getRoutes() as $route) {
            $middleware = $router->gatherRouteMiddleware($route);
            $mode = match (true) {
                in_array(RecordPageView::class, $middleware, true) => PageViewPolicy::EXPLICIT,
                in_array(RecordPageView::class.':'.PageViewPolicy::AUTOMATIC, $middleware, true) => PageViewPolicy::AUTOMATIC,
                $hasIncludes => PageViewPolicy::CONFIGURED,
                default => null,
            };
            $reason = $mode === null ? 'Outside Glance middleware' : $policy->skipReason($route, $mode);
            $name = $policy->routeName($route);
            $group = $name === null ? null : RouteGroups::matchGroup($name, $groups);

            $rows[] = [
                implode('|', $route->methods()),
                '/'.ltrim($route->uri(), '/'),
                $name ?? '—',
                $group === null ? '—' : __($labels[$group]),
                $reason ?? match (true) {
                    $mode === PageViewPolicy::EXPLICIT => 'Eligible (explicit middleware)',
                    $hasIncludes => 'Eligible (configured inclusion)',
                    default => 'Eligible (automatic)',
                },
            ];
        }

        $this->table(['Method', 'Path', 'Route', 'Group', 'Page views'], $rows);
        $this->line('Eligible routes only count successful HTML GET responses.');

        return self::SUCCESS;
    }
}
