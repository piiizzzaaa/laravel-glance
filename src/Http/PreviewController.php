<?php

namespace Piiizzzaaa\Glance\Http;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class PreviewController
{
    public function __invoke(): View
    {
        abort_unless(config('glance.preview_enabled'), 404);

        return view('glance::preview', [
            'recordingEnabled' => config('glance.enabled', false),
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
