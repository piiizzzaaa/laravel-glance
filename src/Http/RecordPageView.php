<?php

namespace Piiizzzaaa\Glance\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\PageViews\PageViewPolicy;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class RecordPageView
{
    private const RECORDED = 'glance.page_view_recorded';

    public function __construct(
        private readonly CounterBuffer $buffer,
        private readonly PageViewPolicy $policy,
    ) {}

    public function handle(Request $request, Closure $next, string $mode = PageViewPolicy::EXPLICIT): Response
    {
        $response = $next($request);
        $route = $request->route();

        if (config('glance.enabled', false)
            && $request->isMethod('GET')
            && $response->isSuccessful()
            && str_starts_with(strtolower((string) $response->headers->get('Content-Type')), 'text/html')
            && ! $request->attributes->has(self::RECORDED)
            && ! Str::contains(strtolower($request->header('Sec-Purpose', '').' '.$request->header('Purpose', '')), ['prefetch', 'prerender'])
            && $route instanceof Route
            && $this->policy->skipReason($route, $mode) === null) {
            $request->attributes->set(self::RECORDED, true);

            try {
                $this->buffer->increment(CounterBuffer::PAGE_VIEWS, now()->toDateString(), $route->getName());
            } catch (Throwable) {
                // A failed analytics write must not interrupt the host response.
            }
        }

        return $response;
    }
}
