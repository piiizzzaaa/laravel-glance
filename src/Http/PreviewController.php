<?php

namespace Piiizzzaaa\Glance\Http;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\Events\EventMeasurements;
use Piiizzzaaa\Glance\PageViews\PageViewStore;
use Piiizzzaaa\Glance\PageViews\RouteGroups;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class PreviewController
{
    public function __invoke(
        Request $request,
        PageViewStore $pageViews,
        CounterStore $counters,
        EventMeasurements $measurements,
        RouteGroups $routeGroups,
        DashboardLocale $locale,
    ): View {
        abort_unless(config('glance.preview_enabled'), 404);

        $groups = $routeGroups->patterns();
        $eventLabels = config('glance.events', []);
        $measurementDefinitions = array_intersect_key(config('glance.event_measurements', []), $eventLabels);
        $requestedGroup = $request->query('group');
        $selectedGroup = is_string($requestedGroup) && array_key_exists($requestedGroup, $groups)
            ? $requestedGroup
            : null;
        $today = now()->toImmutable();
        $report = $pageViews->dailyReport($today->subDays(6), $today, $groups);
        $todayReport = $report[$today->toDateString()] ?? null;
        $trend = [];

        foreach ($report ?? [] as $date => $counts) {
            $trend[$date] = $selectedGroup === null ? $counts['total'] : $counts['groups'][$selectedGroup];
        }

        return view('glance::preview', [
            'recordingEnabled' => config('glance.enabled', false),
            'pageViewsToday' => $todayReport['total'] ?? null,
            'groupReport' => $groups === [] ? null : $todayReport,
            'groupLabels' => $routeGroups->labels($groups),
            'selectedGroup' => $selectedGroup,
            'trend' => $trend,
            'trendMax' => max([1, ...array_values($trend)]),
            'eventLabels' => $eventLabels,
            'eventCounts' => $eventLabels === [] ? null : $counters->eventsToday(array_keys($eventLabels)),
            'eventMeasurements' => $measurementDefinitions === [] ? [] : $measurements->today($measurementDefinitions),
            'locale' => $locale,
        ]);
    }

    public function logo(Request $request): BinaryFileResponse
    {
        abort_unless(config('glance.preview_enabled'), 404);

        $response = response()->file(__DIR__.'/../../glance.png', [
            'Content-Type' => 'image/png',
        ]);
        $response->headers->set('Cache-Control', 'private, no-cache');
        $response->isNotModified($request);

        return $response;
    }
}
