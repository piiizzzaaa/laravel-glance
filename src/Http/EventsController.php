<?php

namespace Piiizzzaaa\Glance\Http;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Piiizzzaaa\Glance\Counters\CounterBuffer;
use Piiizzzaaa\Glance\Counters\CounterStore;
use Piiizzzaaa\Glance\Events\EventCatalog;
use Piiizzzaaa\Glance\Events\EventMeasurements;
use Piiizzzaaa\Glance\PageViews\PageViewDimensions;

final class EventsController
{
    public function __invoke(
        Request $request,
        DashboardLocale $locale,
        EventCatalog $catalog,
        CounterStore $counters,
        EventMeasurements $measurements,
        PageViewDimensions $dimensions,
    ): View {
        $definitions = $catalog->definitions();
        abort_unless(config('glance.preview_enabled') && $definitions !== [], 404);
        $locale->useRequest($request);
        $filters = DashboardFilters::fromRequest($request, []);
        $groups = $catalog->groupLabels();
        $types = $catalog->typeLabels();
        $groupOptions = array_intersect_key($groups, array_flip(array_filter(array_column($definitions, 'group'), 'is_string')));
        $typeOptions = array_intersect_key($types, array_flip(array_filter(array_column($definitions, 'type'), 'is_string')));

        $group = $this->selection($request->query('event_group'), $groupOptions);
        $type = $this->selection($request->query('event_type'), $typeOptions);
        $visible = array_filter($definitions, static fn (array $event): bool => ($group === null || $event['group'] === $group)
            && ($type === null || $event['type'] === $type));
        $selected = $this->selection($request->query('event'), $visible);
        $eventFilters = array_filter(['event_group' => $group, 'event_type' => $type, 'event' => $selected], static fn ($value): bool => $value !== null);
        $query = $eventFilters + $filters->query();

        $counts = $counters->eventsBetween($filters->from, $filters->through, array_keys($visible));
        $comparison = $counts === null ? null : $filters->coveredComparison($counters->firstRecordedEventDay());
        $previousCounts = $comparison === null ? null : $counters->eventsBetween($comparison[0], $comparison[1], array_keys($visible));
        $reported = $selected === null ? $visible : [$selected => $visible[$selected]];
        $days = $counts === null ? [] : $counters->eventDaysBetween($filters->from, $filters->through, array_keys($reported));
        $unit = DashboardPeriodChart::unit($filters, hourly: false);
        $from = $filters->from;
        if ($days !== [] && $from->diffInDays($filters->through) > 366) {
            $from = CarbonImmutable::parse(array_key_first($days), $from->timezone);
        }

        $ranked = $counts ?? [];
        arsort($ranked, SORT_NUMERIC);
        $rows = [];
        $groupTotals = [];
        $previousGroups = [];
        foreach ($ranked as $name => $count) {
            $event = $visible[$name];
            $groupKey = $event['group'] ?? '';
            $groupTotals[$groupKey] = ($groupTotals[$groupKey] ?? 0) + $count;
            $previousGroups[$groupKey] = ($previousGroups[$groupKey] ?? 0) + ($previousCounts[$name] ?? 0);
            $rows[] = $event + [
                'name' => (string) $name,
                'value' => $count,
                'previous' => $previousCounts[$name] ?? null,
                'url' => route('glance.events', ['event' => $name] + $query, absolute: false),
            ];
        }
        arsort($groupTotals, SORT_NUMERIC);
        $groupBars = [];
        foreach ($groupTotals as $key => $count) {
            $groupBars[] = [
                'label' => $key === '' ? $locale->text('event_ungrouped') : $locale->label($groups[$key]),
                'value' => $count,
                'previous' => $previousCounts === null ? null : $previousGroups[$key],
                'url' => $key === '' ? null : route('glance.events', ['event_group' => $key] + array_diff_key($query, ['event' => true]), absolute: false),
            ];
        }
        $measurementDefinitions = count($reported) === 1
            ? array_intersect_key(config('glance.event_measurements', []), $reported)
            : [];

        return view('glance::events', [
            'locale' => $locale,
            'filters' => $filters,
            'eventFilters' => $eventFilters,
            'dimensionLabels' => $dimensions->dashboardLabels(),
            'liveEnabled' => CounterBuffer::liveEnabled(),
            'dataUpdatedAt' => $counters->latestEventBatchAt(),
            'groups' => $groups,
            'types' => $types,
            'groupOptions' => $groupOptions,
            'typeOptions' => $typeOptions,
            'selectedEvent' => $selected,
            'selectedLabel' => $selected === null ? null : $visible[$selected]['label'],
            'counts' => $counts,
            'rows' => $rows,
            'groupBars' => $groupBars,
            'unit' => $unit,
            'series' => $days === [] ? [] : DashboardPeriodChart::bars($from, $filters->through, $unit, $days, $locale),
            'total' => $counts === null ? null : array_sum(array_intersect_key($counts, $reported)),
            'previousTotal' => $previousCounts === null ? null : array_sum(array_intersect_key($previousCounts, $reported)),
            'eventMeasurements' => $measurementDefinitions === [] ? [] : $measurements->between($filters->from, $filters->through, $measurementDefinitions),
        ]);
    }

    private function selection(mixed $value, array $options): ?string
    {
        return is_string($value) && isset($options[$value]) ? $value : null;
    }
}
