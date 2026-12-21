@php
    $paths = [
        'overview' => 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
        'live' => 'M3 12h4l3-7 4 14 3-7h4',
        'views' => 'M4 20V4m0 16h16M8 16v-3m5 3V9m5 7V6',
        'trend' => 'M4 20V4m0 16h16M8 15l4-4 3 2 5-6',
        'measurements' => 'M4 16 16 4l4 4L8 20zm8-8 2 2m-5 1 2 2m-5 1 2 2',
        'routes' => 'M4 5h5v5H4z M15 14h5v5h-5z M9 7h6a3 3 0 0 1 0 6H9a3 3 0 0 0 0 6h6',
        'browser' => 'M4 5h16v14H4z M4 9h16 M7 7h1m2 0h1',
        'os' => 'M3 5h18v12H3z M12 17v4 M8 21h8',
        'device' => 'M5 3h14v18H5z M10 18h4',
        'referrer' => 'M13 5h6v6m0-6-9 9m9 0v5H5V5h5',
        'source' => 'M4 5h6v5H4z M14 14h6v5h-6z M7 10v6h7',
        'geography' => 'M3 12a9 9 0 1 0 18 0 9 9 0 1 0-18 0m0 0h18m-9-9c-5 5-5 13 0 18m0-18c5 5 5 13 0 18',
        'language' => 'M4 6h10M9 3v3m3 0c0 4-3 7-8 9m2-6c1 3 3 5 7 6m1 5 4-9 4 9m-6-3h4',
        'locale' => 'M3 5h18v14H3z M7 9h10M7 13h6m-6 3h3',
        'theme' => 'M20 15a9 9 0 0 1-11-11 9 9 0 1 0 11 11z',
        'events' => 'M13 2 4 14h7l-1 8 10-12h-7z',
        'health' => 'M3 5h18v14H3z M6 12h3l2-4 3 8 2-4h2',
    ];
@endphp
<svg class="report-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="{{ $paths[$name] ?? $paths['views'] }}"></path>
</svg>
