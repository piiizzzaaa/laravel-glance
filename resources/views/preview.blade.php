<!doctype html>
<html lang="{{ $locale->code() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laravel Glance</title>
    <style>
        :root { color-scheme: light dark; --page: #faf9f7; --surface: #fff; --text: #201d1b; --muted: #625c56; --line: #e7e1dc; --accent: #aa382a; }
        @media (prefers-color-scheme: dark) {
            :root { --page: #171513; --surface: #211e1b; --text: #f5f0ea; --muted: #bcb2a9; --line: #3a342e; --accent: #ff9a88; }
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--page); color: var(--text); font: 1rem/1.6 system-ui, sans-serif; }
        main { width: min(100% - 2rem, 52rem); margin: clamp(2.5rem, 10vw, 7rem) auto; }
        header { padding-bottom: 2rem; }
        header img { display: block; width: clamp(4rem, 12vw, 6rem); height: auto; margin-bottom: .75rem; }
        h1 { margin: 0; font-size: clamp(2.5rem, 8vw, 4.5rem); line-height: 1.05; letter-spacing: -.055em; }
        header p { margin: .75rem 0 0; color: var(--muted); }
        section { background: var(--surface); padding: clamp(1.25rem, 4vw, 2rem); border: 1px solid var(--line); border-radius: 1rem; }
        h2 { margin: 0 0 1rem; font-size: 1.15rem; }
        dl { margin: 0; }
        dl div { display: flex; flex-wrap: wrap; justify-content: space-between; gap: .25rem 1rem; padding: .8rem 0; border-top: 1px solid var(--line); }
        dd { margin: 0; color: var(--muted); }
        dd[data-active] { color: var(--accent); font-weight: 600; }
        section + section { margin-top: 1rem; }
        .metric { margin: 0; font-size: 2rem; font-weight: 700; }
        .trend-header { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: .5rem 1rem; }
        .trend-filter { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .trend-filter select, .trend-filter button { border: 1px solid var(--line); border-radius: .4rem; padding: .3rem .6rem; font: inherit; color: var(--text); background: var(--surface); }
        .trend-filter button { cursor: pointer; }
        .trend { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: clamp(.2rem, 2vw, 1rem); padding: 0; margin: 1rem 0 0; list-style: none; }
        .trend li { display: grid; grid-template-rows: 1fr auto; text-align: center; }
        .trend-column { display: flex; flex-direction: column; justify-content: flex-end; align-items: center; min-height: 9rem; border-bottom: 1px solid var(--line); }
        .trend-bar { width: min(60%, 2.5rem); height: var(--bar-height); max-height: 7rem; background: var(--accent); border-radius: .25rem .25rem 0 0; }
        .trend time { padding-top: .35rem; font-size: .75rem; color: var(--muted); }
        .measurement-table { width: 100%; border-collapse: collapse; }
        .measurement-table th, .measurement-table td { border-top: 1px solid var(--line); padding: .6rem .25rem; text-align: left; }
        .measurement-table :is(th, td):not(:first-child) { text-align: right; white-space: nowrap; }
    </style>
</head>
<body>
    <main>
        <header>
            <img src="{{ route('glance.logo') }}" alt="" width="96" height="96">
            <h1>Laravel Glance</h1>
            <p>{{ $locale->text('preview') }}</p>
        </header>
        <section aria-labelledby="page-views">
            <h2 id="page-views">{{ $locale->text('page_views_today') }}</h2>
            <p class="metric">{{ $pageViewsToday === null ? $locale->text('awaiting_migration') : $locale->number($pageViewsToday) }}</p>
        </section>
        @if ($trend !== [])
            <section aria-labelledby="page-views-trend">
                <div class="trend-header">
                    <h2 id="page-views-trend">{{ $locale->text('seven_days') }}</h2>
                    @if ($groupLabels !== [])
                        <form class="trend-filter" action="{{ route('glance.preview') }}" method="get">
                            <label for="trend-group">{{ $locale->text('route_group') }}</label>
                            <select id="trend-group" name="group">
                                <option value="">{{ $locale->text('all_routes') }}</option>
                                @foreach ($groupLabels as $group => $label)
                                    <option value="{{ $group }}" @selected($selectedGroup === (string) $group)>{{ $locale->label($label) }}</option>
                                @endforeach
                            </select>
                            <button type="submit">{{ $locale->text('apply') }}</button>
                        </form>
                    @endif
                </div>
                <ul class="trend">
                    @foreach ($trend as $date => $views)
                        <li>
                            <div class="trend-column">
                                <span>{{ $locale->number($views) }}</span>
                                <span class="trend-bar" aria-hidden="true" style="--bar-height: {{ 7 * $views / $trendMax }}rem"></span>
                            </div>
                            <time datetime="{{ $date }}">{{ $locale->date($date) }}</time>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
        @if ($groupReport !== null)
            <section aria-labelledby="route-groups">
                <h2 id="route-groups">{{ $locale->text('page_views_by_group') }}</h2>
                <dl>
                    @foreach ($groupReport['groups'] as $group => $views)
                        <div>
                            <dt>{{ $locale->label($groupLabels[$group]) }}</dt>
                            <dd>{{ $locale->number($views) }}</dd>
                        </div>
                    @endforeach
                    @if ($groupReport['ungrouped'] > 0)
                        <div>
                            <dt>{{ $locale->text('ungrouped_routes') }}</dt>
                            <dd>{{ $locale->number($groupReport['ungrouped']) }}</dd>
                        </div>
                    @endif
                </dl>
            </section>
        @endif
        @if ($eventLabels !== [])
            <section aria-labelledby="custom-events">
                <h2 id="custom-events">{{ $locale->text('events_today') }}</h2>
                @if ($eventCounts === null)
                    <p>{{ $locale->text('awaiting_migration') }}</p>
                @else
                    <dl>
                        @foreach ($eventLabels as $name => $label)
                            <div>
                                <dt>{{ $locale->label($label) }}</dt>
                                <dd>{{ $locale->number($eventCounts[$name]) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </section>
        @endif
        @if ($eventMeasurements === null)
            <section aria-labelledby="event-measurements">
                <h2 id="event-measurements">{{ $locale->text('measurements_today') }}</h2>
                <p>{{ $locale->text('awaiting_migration') }}</p>
            </section>
        @elseif ($eventMeasurements !== [])
            <section aria-labelledby="event-measurements">
                <h2 id="event-measurements">{{ $locale->text('measurements_today') }}</h2>
                <table class="measurement-table" aria-describedby="estimate-note">
                    <thead>
                        <tr>
                            <th scope="col">{{ $locale->text('measurement') }}</th>
                            <th scope="col">{{ $locale->text('samples') }}</th>
                            <th scope="col">{{ $locale->text('median') }}</th>
                            <th scope="col">{{ $locale->text('p95') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($eventMeasurements as $measurement)
                            <tr>
                                <th scope="row">{{ $locale->label($measurement['label']) }}</th>
                                <td>{{ $locale->number($measurement['samples']) }}</td>
                                @foreach (['median', 'p95'] as $percentile)
                                    <td>
                                        @if ($measurement[$percentile] === null)
                                            —
                                        @else
                                            ≤ {{ $locale->text('value_with_unit', [
                                                'value' => $locale->number(ceil($measurement[$percentile] * 100 / $measurement['divisor']) / 100, 2),
                                                'unit' => $measurement['unit'],
                                            ]) }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p id="estimate-note">{{ $locale->text('estimate_note') }}</p>
            </section>
        @endif
        <section aria-labelledby="status">
            <h2 id="status">{{ $locale->text('integration_status') }}</h2>
            <dl>
                <div>
                    <dt>{{ $locale->text('laravel_package') }}</dt>
                    <dd data-active>{{ $locale->text('loaded') }}</dd>
                </div>
                <div>
                    <dt>{{ $locale->text('custom_events') }}</dt>
                    <dd @if ($recordingEnabled) data-active @endif>{{ $locale->text($recordingEnabled ? 'enabled' : 'disabled') }}</dd>
                </div>
            </dl>
        </section>
    </main>
</body>
</html>
