<?php

namespace Piiizzzaaa\Glance\Http;

use Closure;
use Illuminate\Http\Request;
use Piiizzzaaa\Glance\PageViews\PageViewBuffer;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class RecordPageView
{
    public function __construct(private readonly PageViewBuffer $buffer) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $route = $request->route()?->getName();

        if (config('glance.enabled', false)
            && $route !== null
            && $request->isMethod('GET')
            && $response->isSuccessful()
            && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            try {
                $this->buffer->increment(now()->toDateString(), $route);
            } catch (Throwable) {
                // A failed analytics write must not interrupt the host response.
            }
        }

        return $response;
    }
}
