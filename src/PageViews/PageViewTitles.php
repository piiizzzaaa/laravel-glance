<?php

namespace Piiizzzaaa\Glance\PageViews;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Piiizzzaaa\Glance\GlanceDatabase;

final class PageViewTitles
{
    /**
     * @return array{title: string, locale: string, observedAt: int}|null
     */
    public function capture(Request $request, Response $response, Route $route, ?string $path, int $observedAt): ?array
    {
        if (! config('glance.page_view_titles', true)
            || Str::is(config('glance.page_view_title_exclude_routes', []), $route->getName())
            || str_contains($route->getDomain() ?? '', '{')
            || ($path === null && str_contains($route->uri(), '{'))) {
            return null;
        }

        $title = $request->attributes->get('glance.page_title');

        if ($title === null && $request->query() === []) {
            $title = $this->htmlTitle($response);
        }

        if (! is_string($title) || ! mb_check_encoding($title, 'UTF-8')) {
            return null;
        }

        $title = trim(preg_replace('/[\p{Z}\p{Cc}]+/u', ' ', $title));

        if ($title === '') {
            return null;
        }

        $locale = $this->normalizeLocale(app()->getLocale());

        return [
            'title' => mb_substr($title, 0, 200),
            'locale' => preg_match('/^[a-z0-9-]{1,24}$/D', $locale) ? $locale : 'und',
            'observedAt' => $observedAt,
        ];
    }

    private function htmlTitle(Response $response): ?string
    {
        $content = $response->getContent();

        if (! is_string($content)) {
            return null;
        }

        $prefix = substr($content, 0, 16384);
        $prefix = preg_replace('/<!--.*?(?:-->|\z)/s', '', $prefix);

        if (! preg_match('~<(head|body)\b[^>]*>(.*)~is', $prefix, $head) || strtolower($head[1]) !== 'head') {
            return null;
        }

        $head = preg_replace('~<(script|style|template|noscript)\b[^>]*>.*?(?:</\1\s*>|\z)~is', '', $head[2]);
        $head = preg_split('~</head\s*>|<body\b~i', $head, 2)[0];

        return preg_match('~<title\b[^>]*>(.*?)</title\s*>~is', $head, $match)
            ? html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')
            : null;
    }

    /**
     * @param  list<string>  $routes
     * @param  list<string>  $paths
     * @return array<string, array<string, string>>
     */
    public function forPaths(array $routes, array $paths, string $locale): array
    {
        if ($routes === [] || $paths === [] || ! GlanceDatabase::schema()->hasTable('glance_page_titles')) {
            return [];
        }

        $titles = [];
        $ranks = [];
        $locale = $this->normalizeLocale($locale);
        $fallback = $this->normalizeLocale(config('app.fallback_locale', 'en'));

        $rows = GlanceDatabase::connection()->table('glance_page_titles')->whereIn('route', $routes)->whereIn('path', $paths)
            ->orderByDesc('observed_at')->orderBy('locale')->get();

        foreach ($rows as $row) {
            $rank = match ($row->locale) {
                $locale => 0,
                $fallback => 1,
                default => 2,
            };

            if ($rank < ($ranks[$row->route][$row->path] ?? PHP_INT_MAX)) {
                $titles[$row->route][$row->path] = $row->title;
                $ranks[$row->route][$row->path] = $rank;
            }
        }

        return $titles;
    }

    private function normalizeLocale(string $locale): string
    {
        return strtolower(str_replace('_', '-', $locale));
    }
}
