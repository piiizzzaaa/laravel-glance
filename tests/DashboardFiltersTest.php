<?php

namespace Piiizzzaaa\Glance\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\Http\DashboardFilters;

final class DashboardFiltersTest extends TestCase
{
    public function test_week_uses_calendar_boundaries_and_retains_the_selected_group_when_stepping(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-09 12:00'));
        $filters = DashboardFilters::fromRequest(Request::create('/glance?group=api'), ['api' => ['api.*']]);

        $this->assertSame('2026-12-07', $filters->from->toDateString());
        $this->assertSame('2026-12-09', $filters->through->toDateString());
        $this->assertSame(['date' => '2026-12-06', 'period' => 'week', 'group' => 'api'], $filters->adjacent(-1));
        $this->assertNull($filters->adjacent(1));
    }

    public function test_custom_ranges_shift_by_their_inclusive_length_and_validate_dates(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 12:00'));
        $filters = DashboardFilters::fromRequest(Request::create('/glance?period=custom&from=2026-11-28&to=2026-11-30'), []);

        $this->assertSame(['from' => '2026-12-01', 'to' => '2026-12-03', 'period' => 'custom'], $filters->adjacent(1));
        $this->assertSame(['from' => '2026-11-25', 'to' => '2026-11-27', 'period' => 'custom'], $filters->adjacent(-1));

        foreach ([
            'from=2026-02-29&to=2026-03-01',
            'from=2026-12-07&to=2026-12-08',
            'from=2026-12-05&to=2026-12-04',
        ] as $query) {
            $invalid = DashboardFilters::fromRequest(Request::create('/glance?period=custom&'.$query), []);
            $this->assertTrue($invalid->invalidRange);
            $this->assertSame('week', $invalid->period);
        }

        $long = DashboardFilters::fromRequest(Request::create('/glance?period=custom&from=2020-01-01&to=2026-12-01'), []);
        $this->assertSame('2020-01-01', $long->from->toDateString());
        $this->assertSame('Y', $long->bucketFormat());
    }

    public function test_comparison_uses_previous_calendar_periods_and_matches_elapsed_dates(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-30 12:00'));

        foreach ([
            'period=day' => ['2026-03-29', '2026-03-29'],
            'period=week' => ['2026-03-23', '2026-03-23'],
            'period=month' => ['2026-02-01', '2026-02-28'],
            'period=month&date=2026-02-15' => ['2026-01-01', '2026-01-31'],
            'period=year' => ['2025-01-01', '2025-03-30'],
            'period=year&date=2025-11-18' => ['2024-01-01', '2024-12-31'],
            'period=custom&from=2026-03-01&to=2026-03-03' => ['2026-02-26', '2026-02-28'],
        ] as $query => $expected) {
            $filters = DashboardFilters::fromRequest(Request::create('/glance?'.$query), []);
            $this->assertSame($expected, array_map(fn (CarbonImmutable $date): string => $date->toDateString(), $filters->comparison()));
        }
    }

    public function test_custom_comparison_dates_are_independent_and_survive_period_changes(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-30 12:00'));
        $filters = DashboardFilters::fromRequest(Request::create(
            '/glance?period=custom&from=2026-03-10&to=2026-03-12&compare_from=2026-01-01&compare_to=2026-01-31&group=api',
        ), ['api' => ['api.*']]);

        $comparison = ['compare_from' => '2026-01-01', 'compare_to' => '2026-01-31'];
        $this->assertSame($comparison, $filters->comparisonQuery());
        $this->assertSame($comparison, array_intersect_key($filters->adjacent(-1), $comparison));
        $this->assertNull($filters->coveredComparison(CarbonImmutable::parse('2026-01-02')));
        $this->assertNotNull($filters->coveredComparison(CarbonImmutable::parse('2026-01-01')));

        foreach ([
            'compare_from=2026-02-29&compare_to=2026-03-01',
            'compare_from=2026-03-06&compare_to=2026-03-05',
            'compare_from=2026-03-06',
            'compare_from=2026-03-06&compare_to=2026-03-31',
        ] as $query) {
            $invalid = DashboardFilters::fromRequest(Request::create('/glance?period=day&'.$query), []);
            $this->assertTrue($invalid->invalidComparison);
            $this->assertSame('2026-03-29', $invalid->comparison()[0]->toDateString());
        }
    }
}
