<?php

namespace Piiizzzaaa\Glance\Http;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\PageViews\PageViewDimensions;
use Piiizzzaaa\Glance\PageViews\RouteGroups;

final class ComingSoonController
{
    public function __invoke(
        Request $request,
        DashboardLocale $locale,
        RouteGroups $routeGroups,
        PageViewDimensions $dimensions,
        CounterStore $counters,
        ?string $report = null,
    ): View {
        $labels = $dimensions->dashboardLabels();
        $label = $report === null
            ? (config('glance.events', []) === [] ? null : 'glance::dashboard.events')
            : ($labels[$report] ?? null);
        abort_unless(config('glance.preview_enabled') && $label !== null, 404);
        $locale->useRequest($request);
        $groups = $routeGroups->patterns();

        return view('glance::coming-soon', [
            'locale' => $locale,
            'filters' => DashboardFilters::fromRequest($request, $groups),
            'groupLabels' => $routeGroups->labels($groups),
            'dimensionLabels' => $labels,
            'liveEnabled' => CounterBuffer::liveEnabled(),
            'dataUpdatedAt' => $counters->latestProcessedAt(),
            'pendingReport' => $report,
            'pendingLabel' => $label,
        ]);
    }
}
