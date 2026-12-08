<?php

namespace Piiizzzaaa\Glance\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Route as Routes;
use Illuminate\Support\Str;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\PageViews\PageViewDimensions;
use Piiizzzaaa\Glance\PageViews\PageViewPolicy;
use Piiizzzaaa\Glance\PageViews\PageViewQueryParameters;
use Piiizzzaaa\Glance\PageViews\PageViewTargets;
use Piiizzzaaa\Glance\PageViews\PageViewTitles;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class RecordPageView
{
    private const RECORDED = 'glance.page_view_recorded';

    public function __construct(
        private readonly CounterBuffer $buffer,
        private readonly PageViewPolicy $policy,
        private readonly PageViewDimensions $dimensions,
        private readonly PageViewTargets $targets,
        private readonly PageViewTitles $titles,
        private readonly PageViewQueryParameters $queryParameters,
    ) {}

    public function handle(Request $request, Closure $next, string $mode = PageViewPolicy::EXPLICIT): Response
    {
        $persistPerformance = config('glance.enabled', false) && config('glance.performance_enabled', true);
        $startedAt = $persistPerformance || CounterBuffer::liveEnabled() ? hrtime(true) : null;
        $response = $next($request);
        $responseMicros = $startedAt === null ? null : intdiv(hrtime(true) - $startedAt, 1000);
        $route = $request->route();

        if (config('glance.enabled', false)
            && $request->isMethod('GET')
            && $response->isSuccessful()
            && str_starts_with(strtolower((string) $response->headers->get('Content-Type')), 'text/html')
            && ! $request->attributes->has(self::RECORDED)
            && ! $request->headers->has('X-Livewire-Navigate')
            && ! Str::contains(strtolower($request->header('Sec-Purpose', '').' '.$request->header('Purpose', '')), ['prefetch', 'prerender'])
            && $route instanceof Route
            && $this->policy->skipReason($route, $mode) === null) {
            $request->attributes->set(self::RECORDED, true);

            try {
                $now = now();
                $day = $now->toDateString();
                $target = $this->targets->path($request, $route);
                $content = $responseMicros === null ? false : $response->getContent();
                $this->buffer->recordPageView(
                    $day, $route->getName(), $this->dimensions->server($request), $target,
                    $this->titles->capture($request, $response, $route, $target, $now->getTimestampMs()),
                    $this->queryParameters->capture($request, $route, $target),
                    $responseMicros,
                    is_string($content) ? strlen($content) : null,
                    config('glance.hourly_enabled', true) ? $now->hour : null,
                    $persistPerformance,
                );

                if ($this->dimensions->hasClientDimensions() && Routes::has('glance.signals')) {
                    $token = Crypt::encryptString('glance-v1|'.$day.'|'.$now->timestamp.'|'.Str::random(24).'|'.base64_encode($route->getName()));
                    $response->headers->set('Server-Timing', 'glance-signals;desc="'.$token.'"', false);
                }
            } catch (Throwable) {
                // A failed analytics write must not interrupt the host response.
            }
        }

        return $response;
    }
}
