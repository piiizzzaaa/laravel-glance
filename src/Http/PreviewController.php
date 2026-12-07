<?php

namespace Piiizzzaaa\Glance\Http;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Piiizzzaaa\Glance\PageViews\PageViewStore;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class PreviewController
{
    public function __invoke(PageViewStore $pageViews): View
    {
        abort_unless(config('glance.preview_enabled'), 404);

        $groups = config('glance.route_groups', []);
        $groupReport = $groups === [] ? null : $pageViews->todayByGroup($groups);

        return view('glance::preview', [
            'recordingEnabled' => config('glance.enabled', false),
            'pageViewsToday' => $groups === [] ? $pageViews->today() : $groupReport['total'] ?? null,
            'groupReport' => $groupReport,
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
