<!doctype html>
<html lang="en">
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
    </style>
</head>
<body>
    <main>
        <header>
            <img src="{{ route('glance.logo') }}" alt="" width="96" height="96">
            <h1>Laravel Glance</h1>
            <p>Development preview</p>
        </header>
        <section aria-labelledby="page-views">
            <h2 id="page-views">Page views today</h2>
            <p class="metric">{{ $pageViewsToday === null ? 'Awaiting migration' : number_format($pageViewsToday) }}</p>
        </section>
        @if ($groupReport !== null)
            <section aria-labelledby="route-groups">
                <h2 id="route-groups">Page views by route group</h2>
                <dl>
                    @foreach ($groupReport['groups'] as $label => $views)
                        <div>
                            <dt>{{ $label }}</dt>
                            <dd>{{ number_format($views) }}</dd>
                        </div>
                    @endforeach
                    @if ($groupReport['ungrouped'] > 0)
                        <div>
                            <dt>Ungrouped routes</dt>
                            <dd>{{ number_format($groupReport['ungrouped']) }}</dd>
                        </div>
                    @endif
                </dl>
            </section>
        @endif
        <section aria-labelledby="status">
            <h2 id="status">Integration status</h2>
            <dl>
                <div>
                    <dt>Laravel package</dt>
                    <dd data-active>Loaded</dd>
                </div>
                <div>
                    <dt>Custom events</dt>
                    <dd @if ($recordingEnabled) data-active @endif>{{ $recordingEnabled ? 'Enabled' : 'Disabled' }}</dd>
                </div>
            </dl>
        </section>
    </main>
</body>
</html>
