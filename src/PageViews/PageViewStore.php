<?php

namespace Piiizzzaaa\Glance\PageViews;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class PageViewStore
{
    /**
     * @param  array<string, int>  $counts
     */
    public function store(string $id, array $counts): void
    {
        $connection = DB::connection();

        $connection->transaction(function () use ($connection, $id, $counts): void {
            if ($connection->table('glance_page_view_batches')->insertOrIgnore(['id' => $id]) === 0) {
                return;
            }

            foreach ($counts as $dimension => $count) {
                [$day, $route] = explode('|', $dimension, 2);
                $identity = ['day' => $day, 'route' => $route];
                $connection->table('glance_page_views')->insertOrIgnore($identity + ['views' => 0]);
                $connection->table('glance_page_views')->where($identity)->increment('views', $count);
            }
        }, 3);
    }

    public function today(): ?int
    {
        $query = $this->todayQuery();

        return $query === null ? null : (int) $query->sum('views');
    }

    /**
     * @param  array<string, list<string>>  $groups
     * @return array{total: int, groups: array<string, int>, ungrouped: int}|null
     */
    public function todayByGroup(array $groups): ?array
    {
        $query = $this->todayQuery();

        if ($query === null) {
            return null;
        }

        $counts = array_fill_keys(array_keys($groups), 0);
        $ungrouped = 0;

        foreach ($query->pluck('views', 'route') as $route => $views) {
            foreach ($groups as $label => $patterns) {
                if (Str::is($patterns, (string) $route)) {
                    $counts[$label] += (int) $views;

                    continue 2;
                }
            }

            $ungrouped += (int) $views;
        }

        return ['total' => array_sum($counts) + $ungrouped, 'groups' => $counts, 'ungrouped' => $ungrouped];
    }

    private function todayQuery(): ?Builder
    {
        if (! Schema::hasTable('glance_page_views')) {
            return null;
        }

        return DB::table('glance_page_views')->where('day', now()->toDateString());
    }
}
