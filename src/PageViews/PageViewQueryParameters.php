<?php

namespace Piiizzzaaa\Glance\PageViews;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Piiizzzaaa\Glance\GlanceDatabase;

final class PageViewQueryParameters
{
    /** @return array<string, string> */
    public function capture(Request $request, Route $route, ?string $path): array
    {
        if (str_contains($route->getDomain() ?? '', '{') || ($path === null && str_contains($route->uri(), '{'))) {
            return [];
        }

        $values = [];
        $query = $request->query();

        foreach (config('glance.page_view_query_parameters', [])[$route->getName()] ?? [] as $parameter => $rule) {
            $value = $query[$parameter] ?? null;

            if (! is_string($parameter) || ! preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,31}$/D', $parameter)
                || ! is_string($value) || ! is_array($rule)) {
                continue;
            }

            if (isset($rule['values']) && is_array($rule['values'])
                && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._~-]{0,31}$/D', $value)
                && in_array($value, $rule['values'], true)) {
                $values[$parameter] = $value;
            } elseif (isset($rule['min'], $rule['max']) && is_int($rule['min']) && is_int($rule['max'])
                && $rule['min'] >= 0 && $rule['max'] <= 999999 && $rule['max'] - $rule['min'] < 2000
                && preg_match('/^(0|[1-9][0-9]{0,5})$/D', $value)
                && (int) $value >= $rule['min'] && (int) $value <= $rule['max']) {
                $values[$parameter] = $value;
            }
        }

        return $values;
    }

    /**
     * @param  list<string>  $routeNames
     * @return list<object>
     */
    public function between(CarbonImmutable $from, CarbonImmutable $through, string $search, array $routeNames): array
    {
        $rules = array_intersect_key(config('glance.page_view_query_parameters', []), array_fill_keys($routeNames, true));
        $rules = array_filter($rules);

        if ($rules === [] || ! GlanceDatabase::schema()->hasTable('glance_page_view_query_values')) {
            return [];
        }

        $query = GlanceDatabase::connection()->table('glance_page_view_query_values')
            ->whereBetween('day', [$from->toDateString(), $through->toDateString()])
            ->where(function (Builder $query) use ($rules): void {
                foreach ($rules as $route => $parameters) {
                    $query->orWhere(fn (Builder $query) => $query->where('route', $route)->whereIn('parameter', array_keys($parameters)));
                }
            });

        if ($search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $query) use ($pattern): void {
                $query->whereRaw("LOWER(path) LIKE LOWER(?) ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(route) LIKE LOWER(?) ESCAPE '!'", [$pattern]);
            });
        }

        return $query->selectRaw('route, path, parameter, value, SUM(views) AS views')
            ->groupBy('route', 'path', 'parameter', 'value')
            ->orderByDesc('views')->orderBy('route')->orderBy('path')->orderBy('parameter')->orderBy('value')
            ->limit(25)->get()->all();
    }
}
