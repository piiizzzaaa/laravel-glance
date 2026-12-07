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
}
