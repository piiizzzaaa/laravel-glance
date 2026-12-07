<?php

namespace Piiizzzaaa\Glance\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Orchestra\Testbench\TestCase;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\GlanceServiceProvider;
use Piiizzzaaa\Glance\Http\PageViewsController;
use Piiizzzaaa\Glance\PageViews\PageViewHours;

final class PageViewHoursTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [GlanceServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('glance.preview_enabled', true);
    }

    public function test_hourly_profiles_use_complete_days_and_include_zeroes_for_filtered_routes(): void
    {
        config(['database.default' => 'testing']);
        $this->artisan('migrate')->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 19:00'));

        $batch = [
            'hourly:["2026-12-03",17,"home"]' => 17,
            'hourly:["2026-12-04",10,"home"]' => 5,
            'hourly:["2026-12-04",10,"search"]' => 8,
            'hourly:["2026-12-06",10,"home"]' => 4,
            'hourly:["2026-12-07",10,"home"]' => 100,
        ];
        $store = app(CounterStore::class);
        $store->store(CounterBuffer::PAGE_VIEWS, 'hourly-test', $batch);
        $store->store(CounterBuffer::PAGE_VIEWS, 'hourly-test', $batch);
        $hours = app(PageViewHours::class);

        $average = $hours->averages(CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-07'), ['home']);
        $this->assertSame(3.0, $average[10]);
        $this->assertSame(0.0, $average[17]);
        $this->assertNull($hours->forDay(CarbonImmutable::parse('2026-12-02'), null));
        $this->assertNull($hours->forDay(CarbonImmutable::parse('2026-12-03'), null)[16]);
        $this->assertSame(13, $hours->forDay(CarbonImmutable::parse('2026-12-04'), null)[10]);
        $this->assertNull($hours->forDay(CarbonImmutable::parse('2026-12-07'), null)[20]);
    }

    public function test_monthly_report_groups_by_calendar_week_and_compares_complete_weekdays(): void
    {
        config(['database.default' => 'testing']);
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->artisan('migrate')->assertSuccessful();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00'));

        app(CounterStore::class)->store(CounterBuffer::PAGE_VIEWS, 'weekday-test', [
            '2026-12-01|home' => 80,
            '2026-12-07|home' => 10,
            '2026-12-14|home' => 4,
            '2026-12-20|home' => 99,
        ]);
        $view = $this->app->call(app(PageViewsController::class), [
            'request' => Request::create('/glance/page-views?period=month&lang=en'),
        ]);
        $data = $view->getData();

        $this->assertSame('week', $data['unit']);
        $this->assertSame([80, 10, 103], array_column($data['series'], 'value'));
        $this->assertSame(['label' => 'Mon', 'value' => 7], $data['weekdayProfile'][0]);
        $this->assertSame(['label' => 'Sun', 'value' => 0], $data['weekdayProfile'][6]);
    }
}
