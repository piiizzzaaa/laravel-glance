@php
    $hourlyWindow = $hourlyWindow ?? false;
    $onRoutes = $currentPage === 'routes';
    $onLive = $currentPage === 'live';
    $onHealth = $currentPage === 'health';
    $onTraffic = $currentPage === 'traffic';
    $onEvents = $currentPage === 'events';
    $geoEnabled = \Piiizzzaaa\Glance\PageViews\Geography::enabled();
    $showGeoFilter = $geoEnabled && in_array($currentPage, ['geography', 'page-views'], true);
    $showComparison = in_array($currentPage, ['overview', 'page-views', 'events', 'traffic', 'routes', 'geography'], true);
    [$pageLabel, $pageRoute] = match ($currentPage) {
        'routes' => ['all_routes', 'glance.routes'],
        'live' => ['menu_live', 'glance.live.page'],
        'health' => ['health', 'glance.health'],
        'page-views' => ['page_views', 'glance.page-views'],
        'traffic' => [$dimensionLabels[$dimension], $reportRoute],
        'geography' => ['geography', 'glance.geography'],
        'events' => ['events', 'glance.events'],
        default => ['overview', 'glance.preview'],
    };
    $pageName = $onTraffic ? $locale->label($pageLabel) : $locale->text($pageLabel);
    $pageParameters = $onTraffic ? $reportParameters : [];
    $pageContext = $onRoutes && $search !== '' ? ['q' => $search] : [];
    if ($onTraffic && $selected !== null) {
        $pageContext['value'] = $selected;
    }
    if ($onEvents) {
        $pageContext = $eventFilters;
    }
    $pageQuery = $pageParameters + $pageContext + $filters->query();
    $commonQuery = array_diff_key($filters->query(), ['geo' => true]);
    $overviewUrl = route('glance.preview', $commonQuery, absolute: false);
    $routesUrl = route('glance.routes', $commonQuery, absolute: false);
    $logoStyles = [];
    foreach (['light', 'dark'] as $theme) {
        $logo = config('glance.logo.'.$theme);
        if (is_string($logo) && trim($logo) !== '') {
            $logoUrl = strtr(asset(trim($logo)), ['"' => '%22', '\\' => '%5C', "\n" => '%0A', "\r" => '%0D', "\f" => '%0C']);
            $logoStyles[] = '--brand-custom-'.$theme.': url("'.$logoUrl.'")';
        }
    }
    $activeLanguage = $locale->language();
    $reportLinks = [
        ['icon' => 'overview', 'label' => $locale->text('overview'), 'url' => $overviewUrl, 'current' => $currentPage === 'overview'],
        ...($liveEnabled ? [['icon' => 'live', 'label' => $locale->text('menu_live'), 'url' => route('glance.live.page', $commonQuery, absolute: false), 'current' => $onLive]] : []),
        ['icon' => 'views', 'label' => $locale->text('page_views'), 'url' => route('glance.page-views', $filters->query(), absolute: false), 'current' => $currentPage === 'page-views'],
        ['icon' => 'routes', 'label' => $locale->text('all_routes'), 'url' => $routesUrl, 'current' => $onRoutes],
    ];
    $trafficLinks = [];
    foreach ($dimensionLabels as $key => $label) {
        $builtIn = in_array($key, \Piiizzzaaa\Glance\PageViews\PageViewDimensions::BUILT_IN, true);
        $trafficLinks[] = [
            'icon' => $key,
            'label' => $locale->label($label),
            'url' => $builtIn
                ? route('glance.traffic.'.$key, $commonQuery, absolute: false)
                : route('glance.traffic.dimension', ['dimension' => $key] + $commonQuery, absolute: false),
            'current' => $onTraffic && $dimension === $key,
        ];
    }
    if ($geoEnabled) {
        $trafficLinks[] = [
            'icon' => 'geography',
            'label' => $locale->text('geography'),
            'url' => route('glance.geography', $filters->query(), absolute: false),
            'current' => $currentPage === 'geography',
        ];
    }
    if (config('glance.events', []) !== []) {
        $reportLinks[] = [
            'icon' => 'events',
            'label' => $locale->text('events'),
            'url' => route('glance.events', array_diff_key($commonQuery, ['group' => true]), absolute: false),
            'current' => $onEvents,
        ];
    }
    $reportLinks[] = [
        'icon' => 'health',
        'label' => $locale->text('health'),
        'url' => route('glance.health', $commonQuery, absolute: false),
        'current' => $onHealth,
    ];
    $menuSections = ['reports' => $reportLinks, 'traffic' => $trafficLinks];
@endphp
<!doctype html>
<html lang="{{ $locale->code() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageName }} · Laravel Glance</title>
    <script src="{{ route('glance.dashboard.asset', ['asset' => 'dashboard.js'], absolute: false) }}"></script>
    <link rel="stylesheet" href="{{ route('glance.dashboard.asset', ['asset' => 'dashboard.css'], absolute: false) }}">
</head>
<body @if ($onLive) data-live-page @endif>
    <header class="topbar">
        <a class="brand" href="{{ $overviewUrl }}" aria-label="Laravel Glance"
            @if ($logoStyles !== []) style="{{ implode('; ', $logoStyles) }}" @endif></a>
        <div class="topbar-page">
            <h1>{{ $pageName }}</h1>
            <p class="topbar-period">
                @if ($onLive)
                    {{ $locale->text('live_window') }}
                    <span class="topbar-freshness" data-live-freshness hidden title="{{ $locale->text('data_updated_at') }}">
                        <span class="sr-only">{{ $locale->text('data_updated_at') }}</span>
                        <time></time>
                    </span>
                @elseif ($onHealth)
                    {{ $locale->text('health_checked') }}
                    <time datetime="{{ $checkedAt->toIso8601String() }}">{{ $locale->date($checkedAt->toIso8601String(), 'L LT') }}</time>
                @else
                    @if ($hourlyWindow)
                        {{ $locale->range(...$filters->displayedHourRange(), withTime: true) }}
                    @else
                        {{ $locale->range($filters->from, $filters->through) }}
                    @endif
                    @if ($dataUpdatedAt !== null)
                        <span class="topbar-freshness" title="{{ $locale->text('data_updated_at') }}">
                            <span class="sr-only">{{ $locale->text('data_updated_at') }}</span>
                            <time datetime="{{ $dataUpdatedAt->toIso8601String() }}">{{ $locale->date($dataUpdatedAt->toIso8601String(), 'L LT') }}</time>
                        </span>
                    @endif
                @endif
            </p>
        </div>
        <div class="topbar-controls">
            <details class="language-menu" id="glance-languages">
                <summary class="topbar-action"
                    aria-label="{{ $locale->text('language_selection') }} · {{ $locale::LANGUAGES[$activeLanguage] }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M9 6.371c0 4.418 -2.239 6.629 -5 6.629 M4 6.371h7 M5 9c0 2.144 2.252 3.908 6 4 M12 20l4 -9l4 9 M19.1 18h-6.2 M6.694 3l.793 .582"></path>
                    </svg>
                    <span class="language-code" aria-hidden="true">{{ $activeLanguage }}</span>
                </summary>
                <ul>
                    @foreach ($locale::LANGUAGES as $language => $name)
                        <li>
                            <a href="{{ route($pageRoute, [...$pageQuery, 'lang' => $language], absolute: false) }}"
                                lang="{{ $language }}" @if ($activeLanguage === $language) aria-current="true" @endif>
                                {{ $name }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </details>
            <button type="button" class="topbar-action" id="glance-theme" aria-label="{{ $locale->text('dark_mode') }}" title="{{ $locale->text('dark_mode') }}">
                <svg class="theme-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 3c.132 0 .263 0 .393 0a7.5 7.5 0 0 0 7.92 12.446a9 9 0 1 1 -8.313 -12.454l0 .008"></path>
                </svg>
                <svg class="theme-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M8 12a4 4 0 1 0 8 0a4 4 0 1 0 -8 0 M3 12h1m8 -9v1m8 8h1m-9 8v1m-6.4 -15.4l.7 .7m12.1 -.7l-.7 .7m0 11.4l.7 .7m-12.1 -.7l-.7 .7"></path>
                </svg>
            </button>
        </div>
    </header>

    <div class="workspace" id="glance-workspace">
        <details class="sidebar" id="glance-nav" open>
            <summary class="sidebar-toggle" aria-controls="glance-nav-panel" aria-label="{{ $locale->text('sidebar') }}" title="{{ $locale->text('sidebar') }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="5" width="18" height="14" rx="2"></rect>
                    <path d="M9 5v14"></path>
                </svg>
            </summary>
            <aside class="side-panel" id="glance-nav-panel" aria-labelledby="glance-nav-title">
                <header class="panel-header">
                    <h2 id="glance-nav-title">{{ $locale->text('sidebar') }}</h2>
                </header>
                <div class="sidebar-content">
                    <span class="sr-only" role="status" data-filter-status data-message="{{ $locale->text('filter_pending') }}"></span>
                    @yield('primary-filters')
                    @unless ($onLive || $onHealth)
                        @include('glance::partials.dashboard-filters')
                    @endunless
                    <nav class="panel-links" aria-label="{{ $locale->text('route_navigation') }}">
                        @foreach ($menuSections as $section => $links)
                            @if ($links !== [])
                                <section aria-labelledby="glance-menu-{{ $section }}">
                                    <h3 id="glance-menu-{{ $section }}">{{ $locale->text($section) }}</h3>
                                    <ul>
                                        @foreach ($links as $link)
                                            <li>
                                                <a href="{{ $link['url'] }}" @if ($link['current'] ?? false) aria-current="page" @endif>
                                                    @include('glance::partials.report-icon', ['name' => $link['icon']])
                                                    <span>{{ $link['label'] }}</span>
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </section>
                            @endif
                        @endforeach
                    </nav>
                    @yield('tools')
                </div>
            </aside>
        </details>

        <main class="stage" id="glance-content">
            <div class="stage-content">
                @if (!$onLive && !$onHealth && $filters->invalidRange)
                    <p class="filter-error" role="status">{{ $locale->text('invalid_range') }}</p>
                @endif
                @if ($showComparison && $filters->invalidComparison)
                    <p class="filter-range-error" role="status">{{ $locale->text('comparison_invalid') }}</p>
                @endif
                @if ($showComparison && $filters->period === 'day' && !$hourlyWindow)
                    <p class="report-context">{{ $locale->text('daily_period_scope', ['date' => $locale->date($filters->through->toDateString(), 'L')]) }}</p>
                @endif
                @yield('content')
            </div>
        </main>

        <div class="workspace-scrim" aria-hidden="true"></div>
    </div>
</body>
</html>
