# Laravel Glance

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="glance_dark_with_text_ice.png">
  <img src="glance_light_with_text.png" alt="Glance" width="160">
</picture>

Glance is a lightweight, privacy-conscious web analytics package for Laravel. It records server-side page views on selected routes, shows a daily total, and exposes an API for custom events.

## Local installation

The package targets Laravel 13 and PHP 8.3 or later. To install it into a Laravel application next to this checkout, run the following from the application's root. Adjust the path to match your checkout.

```sh
composer config repositories.glance path ../laravel-glance
composer require piiizzzaaa/laravel-glance:dev-main
php artisan glance:install
```

Laravel registers the service provider through package discovery. The install command publishes `config/glance.php` and preserves any existing config file.

## Install a tagged release

Add the Glance GitHub repository to the host application's Composer configuration and require the release you want to deploy.

```sh
composer config repositories.glance vcs https://github.com/piiizzzaaa/laravel-glance.git
composer require piiizzzaaa/laravel-glance:0.6.0
php artisan glance:install
```

Commit the host application's `composer.json` and `composer.lock`. Production installs from that lock file with `composer install --no-dev --optimize-autoloader`. Keep local path repositories in development checkouts with their own lock files. A lock file generated with a path repository requires that checkout on the installation host.

Configure the host application's Redis connection and `viewGlance` gate before enabling Glance. Run `php artisan migrate --force` during deployment, then enable `GLANCE_ENABLED` and `GLANCE_PREVIEW_ENABLED` and refresh the host application's cached configuration. Run `php artisan glance:work --watch` under the application's process manager.

### Separate analytics database

Define a Laravel database connection in the host application's `config/database.php` and set `GLANCE_DB_CONNECTION` to its name. With an empty setting, Glance uses the application's default connection and the regular Laravel migrations. With a separate connection, run `php artisan glance:migrate --force` on installation and during upgrades to run just the Glance migrations. The worker, reports, Health and `glance:prune` use the selected connection.

#### Move an existing SQLite installation

Define the target connection with a new, writable SQLite path. Digitalisate uses the connection name `glance`, with the path defaulting to `database/glance.sqlite` and configurable through `GLANCE_DB_DATABASE`. Refresh Laravel's configuration cache to register the new connection. Keep the current Glance connection selected during preparation.

Before copying, back up the source database and stop the Glance worker and any scheduled commands that write Glance statistics, including prune. Leave the Redis buffer in place. From the Laravel application directory run the following, adjusting `sqlite` to the actual name of the source connection.

```bash
php artisan glance:migrate --database=glance --force
php artisan glance:copy-sqlite --from=sqlite --to=glance
```

The migration command can create the SQLite file if its parent directory exists and is writable. The copy transfers the Glance tables, including the batch receipts and prune status, into the initialized database. It verifies row counts in the same transaction. Both connections must point to separate SQLite files with matching Glance schemas and without table prefixes. The destination Glance tables must be empty. A failed copy rolls back all inserted rows.

After confirming the reported row counts, set `GLANCE_DB_CONNECTION=glance` in the host application's `.env`. Run `php artisan config:cache`, restart the worker and any long-running Laravel web processes, and resume the Glance schedule. Check historical totals and fresh worker activity in Glance. Keep the source database as a backup. If you switch back after the new worker has processed batches, reconcile the aggregates and receipts created since the switch before resuming the old connection.

## Custom events

The host application's developer defines which actions count as events and where to emit them. Set `GLANCE_ENABLED=true` and add a stable event name with a display label under `events` in the host application's `config/glance.php`.

```php
'events' => [
    'pdf.download_started' => 'PDF downloads started',
],
```

In the host application's Laravel code, call `Glance::record()` at the point that matches the action you want to count. For a browser action, send the signal to an application endpoint and validate its input before calling Glance.

```php
use Piiizzzaaa\Glance\Facades\Glance;

Glance::record('pdf.download_started', [
    'file_size_bytes' => $fileSizeBytes,
    'generation_ms' => $generationMs,
]);
```

The call dispatches an `AnalyticsEvent` through Laravel's event dispatcher when enabled. Glance counts the names registered in `events`. Run the package migrations and `glance:work` to persist daily totals. Dashboard users can see those totals in **Events** and change the reporting period. Changes to event definitions and emission points happen in the host application.

### Event types and groups

The **Events** report shows the trend, totals by event and by group, and a detail view for each event. Filters by event group and type work alongside the date filter. Click an event name to see its trend and configured measurements.

Glance supplies the types `download`, `search`, `share`, `interaction`, `conversion` and `error`. Glance infers them from matching name prefixes such as `search.*` and `pdf.download_*`. Set an event's `type` explicitly to choose a different type. Register your own types or change built-in labels under `event_types`.

Define reporting groups under `event_groups`. A group accepts a label or a definition with a label and exact names or wildcard patterns in `events`. A group assigned explicitly on an event takes precedence. Otherwise, Glance uses the first matching group. The original `name => label` format remains supported.

```php
'event_types' => [
    'citation' => 'Citation',
],
'event_groups' => [
    'exports' => ['label' => 'Exports', 'events' => ['pdf.*']],
    'research' => 'Research',
],
'events' => [
    'pdf.download_started' => 'PDF downloads started',
    'citation.copied' => [
        'label' => 'Citation copied',
        'type' => 'citation',
        'group' => 'research',
    ],
],
```

In this example, the PDF event uses the built-in `download` type and the `exports` group. Event types and groups are assigned at report time, so changes classify existing counts too. Event groups are independent of Laravel route groups.

### Numeric measurements

To aggregate selected numeric properties, define them under `event_measurements` for the same event:

```php
'event_measurements' => [
    'pdf.download_started' => [
        'generation_ms' => [
            'label' => 'PDF generation time',
            'unit' => 's',
            'divisor' => 1000,
            'max' => 86400000,
        ],
        'file_size_bytes' => [
            'label' => 'PDF file size',
            'unit' => 'MiB',
            'divisor' => 1048576,
            'max' => 2147483648,
        ],
    ],
],
```

Send a non-negative integer in the named event property. `max` caps accepted values in their original unit. `divisor` converts them to the display unit. Glance stores daily bucket counts and shows estimated upper bounds for the median and p95. Other event properties remain available to the host's Laravel listeners. Avoid passing personal data or secrets. Apply migrations and refresh the host application's cached configuration before starting the worker with changes.

## Page views

Run `php artisan migrate` to create the Glance aggregate tables. Configure a Redis connection in the host, set `GLANCE_REDIS_CONNECTION` to its name if it is different from `default`, and enable recording with `GLANCE_ENABLED=true`. Prefer a connection with short connection and read timeouts for request capture.

For a local Redis instance, follow the [Redis installation guide](https://redis.io/docs/latest/operate/oss_and_stack/install/install-stack/).

Glance automatically considers named GET routes in Laravel's `web` group once recording is enabled. It counts successful HTML responses and skips requests marked for prefetching or prerendering. Common internal route names and paths, routes using the standard authentication or authorization middleware, and routes outside the web group are excluded from automatic capture.

The host application's Laravel routes supply the route names and URI templates. Developers select routes and define reporting groups in `config/glance.php` or opt in with middleware. Dashboard users can filter the collected statistics by date and route group.

Run `php artisan glance:routes` to see eligibility, reporting groups, and the reason a route is skipped.

Set `GLANCE_PAGE_VIEW_MODE=manual` to collect only explicitly included routes. Set this before upgrading an active installation if you want to keep its existing explicit route selection. Add the `glance.pageview` middleware to an individual route or Laravel route group to opt in explicitly. For example:

```php
Route::get('/', HomeController::class)->middleware('glance.pageview')->name('home');
```

Run `php artisan glance:work` to persist a buffered batch. Use `php artisan glance:work --watch` for a long-running worker that retries temporary failures every five seconds. A request continues if its Redis write fails, and that page view is skipped. When the database is unavailable, the claimed batch stays in Redis and the worker retries it. The preview shows today's persisted total in the app's timezone.

A page view is an eligible successful HTML GET that reaches Laravel. Tagged prefetch and prerender requests, redirects, Livewire navigation requests and browser-cache restorations are outside that metric. Livewire uses the same navigation header for its speculative and committed requests, so counting confirmed Livewire navigations would require a browser signal. Page-view totals count requests. Unique visitors are outside the current release.

### Live page views

The overview shows the total and per-second activity for the last 60 seconds across eligible routes. It refreshes every three seconds while the overview is visible. Live views remain current across all routes when historical filters are applied.

Open **Live** for the full-width chart and a ticker of the latest 25 eligible page views still inside the live window. Each entry shows the route name, public path or registered route template, server time to produce the response, and the size of the HTML body when available. The averages cover all measured page views in the live window. Browser loading, additional assets and transfer compression are outside those measurements. The ticker records no query strings or visitor identifiers and is never written to SQL.

With collection and dashboard preview enabled, the existing Redis write updates an expiring counter and a bounded list. The protected dashboard endpoint reads the window in one Redis operation. Live statistics work independently of the SQL worker. Set `GLANCE_LIVE_ENABLED=false` to turn off live counters and polling.

### Data retention

Glance keeps a rolling window of 90 calendar days by default, including today in the app's timezone. Set `GLANCE_RETENTION_DAYS` to choose another window for daily aggregates and last-seen titles. Preview expired rows with `php artisan glance:prune --dry-run` and delete them with `php artisan glance:prune`. Schedule the latter daily in the host app, for example `Schedule::command('glance:prune')->daily()->withoutOverlapping();`.

The worker skips expired observations from delayed batches. It accepts a claimed batch for up to 90 days and retains its deduplication receipt for that period. Existing receipts receive a timestamp when the retention migration runs. Stop old workers before the upgrade, apply migrations, then start workers with the updated package.

### Glance Health

Open **Glance Health** from the dashboard or at `/glance/health` with the default base path. The page uses the same `viewGlance` gate as the other reports. It shows the last worker signal, whether the worker is retrying or has a stale signal, its PHP allocation, process RSS on Linux, and CPU usage averaged between signals as a percentage of one core. A watch worker writes a signal about every 15 seconds and the dashboard marks it stale after 45 seconds. With multiple workers sharing the same Redis prefix, the page displays the latest signal from one worker.

The Redis check counts buffered aggregate fields and estimates Glance key memory with a bounded scan. It shows when the estimate covers only part of the keyspace. Temporary keys include live traffic, referrer limits and client-signal deduplication. Glance does not use a Laravel cache store. SQL sizes include Glance tables and indexes where the database driver reports those sizes. Unsupported measurements display a dash. These checks run when the health page is opened and add no queries to ordinary page views.

After upgrading to 0.2, run migrations and restart the worker. **Last successful prune** records when `glance:prune` completes and how many rows it removed. A dry run does not update this record. Schedule pruning separately from the worker.

### Include or exclude routes and groups

Put any of these lists in the host application's `config/glance.php`:

| Match by | Include | Exclude |
|---|---|---|
| Named route or wildcard | `page_view_include_routes` | `page_view_exclude_routes` |
| Path or wildcard matched against the route URI template | `page_view_include_paths` | `page_view_exclude_paths` |
| Reporting group ID from `route_groups` or a detected package group | `page_view_include_groups` | `page_view_exclude_groups` |

Use both entries to exclude `/cms` and all of its descendants:

```php
'page_view_exclude_paths' => ['/cms', '/cms/*'],
```

For an example inclusion list, select a single named route and an entire reporting group:

```php
'page_view_include_routes' => ['home'],
'page_view_include_groups' => ['search'],
```

In this example, `search` is a group ID defined under `route_groups`. A group rule can also refer to the detected `pulse` or `filament` group.

Inclusion lists combine with OR. Adding any inclusion rule limits collection to matching routes and routes with explicit `glance.pageview` middleware, including routes outside the default web group. Exclusions take precedence over all forms of inclusion. A group rule applies whenever a route matches that group's patterns, even if an earlier group is displayed in the dashboard. Use group IDs in these lists so translated labels can change independently.

The rules apply to incoming requests and control visibility in the route directory and recorded paths. Existing aggregates are kept. Refresh any host configuration cache after changing the rules, then inspect the full route inventory and exclusion reasons with `php artisan glance:routes`.

### Route groups in the dashboard

Define reporting groups under `route_groups` in the host application's `config/glance.php`:

```php
'route_groups' => [
    'Home' => ['home'],
    'Search' => ['search.*'],
    'Content' => ['articles.show', 'collections.*'],
],
```

Each group lists exact route names or wildcard patterns. The first matching group gets the count. Routes without a match appear under **Ungrouped routes** once they have views. Group definitions are applied when the dashboard is rendered, including to previously stored counts.

The sidebar offers the last 24 hourly buckets, 7, 30 or 365 calendar days, and an inclusive custom date range. Day windows include the current hour, and longer presets include the current day in the app's timezone. The arrows move through windows of the same length. Changes to custom dates and route search apply after a three-second pause.

**Overview** and **Page views** use hourly counts for the 24-hour window when they are available. Reports with daily aggregates, including events, traffic dimensions, geography and the route directory, show the selected end date in that view. Page views filtered by geography and historical page views without hourly counts also use the selected date.

Trend arrows and signed percentages compare the visible counts with the preceding window of the same length. An increase from zero displays **New**. The percentages in traffic rankings show each category's share of views in the primary range. The comparison retains the same route-group, event or traffic-category filters.

Open **Comparison period** in the sidebar to select a second date range independently, including a different length. The main count stays tied to the primary range and shows the second range's total underneath when the comparison is custom. Glance omits trend arrows if either range starts before the first retained data for that report.

The group filter applies to page views, routes and their traffic breakdowns. Built-in **API** matches route names `api` and `api.*`, as well as named routes under `/api`. It follows your existing collection rules. Custom events and their measurements use the selected dates across all routes. The overview ranks the five most visited routes. **All routes** includes eligible routes with zero views in a tree.

**Page views** has a dedicated trend, a ranking of the eight most viewed routes, averages by hour and weekday when there is enough coverage, and a group comparison for **All routes**. The trend uses hours for a day, days for a week, calendar weeks for a month and months for a year. Custom ranges pick the granularity according to length. The time-of-day profile uses complete days in the app timezone and starts after the hourly migration. Historical daily totals cannot be split into hours. Set `GLANCE_HOURLY_ENABLED=false` to stop collecting hourly counts. During an upgrade, stop old workers and run migrations before restarting workers and enabling hourly collection.

The top bar offers English, German, Spanish and French and a sun/moon appearance toggle. Language is saved in the current Glance session and leaves the host application's language unchanged. Appearance follows the system until the first toggle. An explicit choice is saved in the browser and selects the corresponding logo. The left sidebar opens by default and scrolls independently. The group and date filters sit above the grouped report navigation, followed by any route tools. On wider screens it occupies one quarter of the dashboard width. On smaller screens it opens over the reports.

To brand the top bar, set the light and dark logos in the host application's `config/glance.php`. Use a path relative to the application's `public/` directory or an absolute image URL.

```php
'logo' => [
    'light' => 'branding/glance-light.svg',
    'dark' => 'branding/glance-dark.svg',
],
```

If you use the package defaults, you can also set `GLANCE_LOGO_LIGHT` and `GLANCE_LOGO_DARK` in the host application's environment. Each theme uses the bundled logo if its entry is omitted, empty or `null`. Refresh Laravel's configuration cache after changing either setting.

### Traffic dimensions

Glance records browser family, OS family, device type, external referrer hostname, source channel, browser language and application language by default. Change the `page_view_dimensions` list in the host config to choose a subset. The traffic breakdown shows up to eight values per dimension. For a selected group, breakdowns are based on data collected after the per-route dimensions migration. Stop old workers, apply migrations and restart workers on upgrade before serving traffic with the new package.

Source channels are DOI, campaign, direct or no referrer, internal, search, social and referral. Glance reads the hostname from external HTTP(S) referrers and buckets domains above `referrer_hosts_per_day` under **Other domains**. Glance stores no raw user agent, IP address or referrer path. Query parameter values require explicit configuration. Browser, OS and device classification is coarse and based on browser headers.

An untagged visit referred by `doi.org` or `dx.doi.org` uses the **DOI** channel. To track visits through DOI registrations you control, add `utm_source=doi` to the registered landing URL. That marker also selects **DOI** when a browser supplies a referring website or omits the header. Other non-empty `utm_source` values use **Campaign**. The referring domain remains the one supplied by the browser. During a redirect the browser may report the originating website, or omit the referrer, so an untagged visit can be attributed only from the headers that arrive.

Select **DOI** in **Traffic source** to see referring domains and their share of DOI page views in the selected period and route group. Glance records this breakdown when both `source` and `referrer` are enabled. A missing external domain or a DOI resolver hostname counts as **Unknown origin**. The daily hostname limit still applies, and **Other domains** includes domains outside the displayed ranking. DOI views recorded before the breakdown was enabled appear as **Origin tracking unavailable**. The breakdown uses the existing aggregate tables and leaves the total page view count unchanged.

**Traffic source** and **Referring domains** have dedicated reports with a period trend, ranked shares and the most viewed routes. Select a channel or domain in the ranking to filter the trend and route ranking. Each share uses all views with that dimension recorded in the selected period and group. The referring-domain count excludes the **Other domains** bucket. The traffic trend uses daily counts and groups them into weeks, months or years for longer periods. Route rankings use observations collected after per-route traffic recording began.

Open **Browser**, **Operating system**, **Device type**, **Browser language** or **App language** under **Traffic**. Select one or more categories to filter the pie chart, view count, trend and top pages while keeping the date range and route group. The pie shows each selected category's share of the displayed views. Use the reset link above the legend to show the full breakdown again. These reports use the existing daily aggregates and are available when the respective dimension (`browser`, `os`, `device`, `language` or `locale`) is enabled in `page_view_dimensions`.

**Browser language** uses the primary language of the browser's highest-priority entry in `Accept-Language`. Regional variants such as `de-DE` and `de-AT` are grouped under `de`. The dashboard displays localized language names when PHP's Intl extension recognizes the code.

The browser, operating system and device legends include [Tabler Icons](https://github.com/tabler/tabler-icons) under the [MIT license](LICENSE.tabler-icons). Glance classifies browsers, operating systems and devices from request headers. Unidentified values are grouped under **Unknown**. Recognized bots have their own category in the browser and device reports. Rendering engines such as Blink, Gecko and WebKit would require their own dimension because the same browser family can use different engines across platforms.

**App language** uses the Laravel locale active when the page was served. Like **Browser language**, it groups regional variants under their primary language.

### Concrete target paths

The route counter uses the named Laravel route. Its registered template appears in the route directory. For tracked routes with public identifiers, add their path parameters to the host config:

```php
'page_view_target_parameters' => [
    'viewer.byRetroId' => ['retro_id'],
],
```

An eligible request can then add a separate count for a concrete path such as `/view/retro_123`. Every parameter present in the path has to be allowed and contain a short identifier made up of letters, digits, dots, underscores, tildes or hyphens. The first character must be a letter or digit. The path is capped at 400 bytes. Use this for public document IDs or slugs. Glance omits query strings from the target report.

**All routes** shows up to 25 concrete paths under each registered route template, ranked by views in the selected period. Each path's views are included in its template's total. Search by concrete path or route name to find other paths. Concrete path counts start after the parameter is enabled and the migration is applied. Earlier totals contain only the route name and have no concrete path breakdown. Apply the migration and restart the worker before collecting concrete paths.

The route tree shows average server response time and HTML response size for each template and captured concrete path. Its trend arrows compare the averages for the same route or path with the previous period or the range selected under **Comparison period**. The report displays the comparison dates above the tree and indicates when the visible rows have no matching performance measurements. Shorter response times and smaller HTML responses are shown in green. Each change uses the available samples for that metric in both ranges. A response without a measurable body contributes only to the response-time average. The size is the server-side HTML body before transfer compression. Set `GLANCE_PERFORMANCE_ENABLED=false` to stop collecting these historical averages. Live metrics use their own switch. Stop old workers and finish migrating before enabling collection with 0.2.

### Query parameters

Query metrics are off by default. For an eligible named route, allow a parameter with a list of public values or an inclusive integer range.

```php
'page_view_query_parameters' => [
    'viewer.byRetroId' => ['p' => ['min' => 1, 'max' => 2000]],
    'search.index' => ['sort' => ['values' => ['recent', 'relevance']]],
],
```

Ranges support up to 2,000 distinct integers between 0 and 999999. List values are case-sensitive tokens of up to 32 ASCII letters, digits, dots, underscores, tildes or hyphens starting with a letter or digit. Missing parameters, arrays and invalid values are skipped. Keep search terms, credentials and personal information out of the allowlist. Parameterized routes need a concrete public path configured before query metrics can be stored.

Each value is counted separately under **All routes**, with up to 25 entries in the selected period. Use route search to narrow the results to a document or route. Parameters appear in their own columns and leave route totals and URL paths intact. Changing a parameter in browser history without a request to Laravel leaves the server metric unchanged.

### Page titles

Glance reads the HTML document title on eligible page views and displays the latest title per named route or concrete public path and application locale in **All routes**. It prefers the dashboard locale, then the application's fallback locale, then the most recently observed title. Existing views remain counted and titles appear as pages are visited again.

Automatic extraction skips requests with query strings and routes with parameters whose concrete path Glance cannot record. Applications can set a verified public title via the request attribute `glance.page_title` to cover query-based navigation on eligible pages. Keep user input and personal data out of that attribute. Titles are plain text and limited to 200 characters. Set `GLANCE_PAGE_VIEW_TITLES=false` to stop recording titles, or add route names and wildcards to `page_view_title_exclude_routes` to skip title collection for routes with personalized titles.

Before upgrading an active installation, stop the worker and disable title capture during the rollout. Apply migrations and restart the worker with the updated package before enabling title capture.

### Countries and regions

For a free database, use [MaxMind GeoLite2 Country](https://dev.maxmind.com/geoip/geolite2-free-geolocation-data/). Create a free MaxMind account and choose the binary Country database under [Download Files](https://support.maxmind.com/knowledge-base/articles/download-and-update-maxmind-databases#download-databases-through-the-account-portal). Extract `GeoLite2-Country.mmdb` and place it outside the public directory. The license key is for automated downloads and stays outside Glance. Set up [database updates](https://dev.maxmind.com/geoip/updating-databases/) and credit the data provider as required by the [GeoLite terms](https://www.maxmind.com/en/geolite/eula).

Set `GLANCE_GEOIP_DATABASE` to the absolute path of a readable local MaxMind GeoIP2 or GeoLite2 Country `.mmdb` file. Glance reads the country from Laravel's client IP for each eligible page view. Configure Laravel's trusted proxies when running behind a reverse proxy or CDN. Glance persists only the country code or an unknown classification and makes no lookup requests to external services. Keep the database updated by replacing the file atomically. A missing database or an unresolved IP is counted as unknown. Leave the path empty to turn off geographic collection and hide the report.

Open **Traffic → Countries** to see a world map colored by page views, a country ranking and a time series. Choose a country on the map or select a country or continent in the sidebar. The selection applies to **Countries** and **Page views**, including route-group and period comparisons. These reports use daily geographic aggregates. Browser reports, individual route details and hourly profiles do not have a geographic breakdown. Geographic statistics start when collection is enabled. No additional database migration is needed for an installation with the existing traffic dimensions tables.

Map boundaries and continent membership come from [Natural Earth](https://www.naturalearthdata.com/downloads/110m-cultural-vectors/), with smaller territories supplemented from its 1:50m data. The country ranking also includes locations without a visible shape.

### Custom page-view dimensions

Define a finite list of accepted values under `custom_page_view_dimensions` in the host's Glance config. Use a lowercase key containing letters, digits or underscores and starting with a letter. For example:

```php
'custom_page_view_dimensions' => [
    'theme' => [
        'label' => 'glance::dashboard.theme',
        'values' => [
            'dark' => 'glance::dashboard.dark',
            'light' => 'glance::dashboard.light',
        ],
        'client' => true,
    ],
],
```

Each configured dimension gets a report under **Traffic** with category filters, a trend, top pages and a period comparison. Glance uses the configured labels and the existing daily aggregates. Only views for which Glance received a value for that dimension contribute to its totals.

For a server dimension, omit `client` and set the `glance.dimensions` request attribute from host middleware. For example, set it to `['edition' => 'public']` after defining the `edition` dimension and its accepted values.

For browser dimensions, read the `glance-signals` description from the page's Navigation Timing `serverTiming` entries. Send a same-origin JSON POST with `{ token, values }` to the named route `glance.signals`, including the host's Laravel CSRF token. Use the actual theme selected by the host. Glance accepts one set of client dimensions per eligible server page view and expires the token after 15 minutes. Its traffic view displays only received samples. Laradigi includes an example that reads its current theme from Alpine.

Apply the package migrations when first installing Glance. These reports require no additional migrations when upgrading an installation that already collects dimensions. Numeric metrics remain available through `event_measurements`.

Glance adds reporting groups for Pulse and Filament when those packages register routes. It uses the route names, so custom paths and multiple Filament panels work. Add the middleware to internal routes only when you want to collect their usage. To opt in to Pulse, add `glance.pageview` to the host's `pulse.middleware` list. For a Filament panel, add it to the panel's authenticated middleware, preserving its authorization middleware. Set `package_groups.pulse` or `package_groups.filament` to `false` in the Glance config to hide that built-in group. Custom Glance route groups take precedence over package groups.

Use the optional `route_group_labels` map to set display labels independently of stable group IDs. Group, event and measurement labels can be plain text or namespaced Laravel translation keys.

## Preview

Set `GLANCE_PREVIEW_ENABLED=true` and define a `viewGlance` gate in your application to make `/glance` available to authorized users. The preview reports the package and custom-event status.

Set `GLANCE_PATH=admin/analytics` in your application's environment to mount Glance at `/admin/analytics`. You can also set `path` in the published `config/glance.php`. Choose a path available in your application and rebuild any configuration and route caches after changing it. Use the named route `glance.preview` when linking to the preview.

The dashboard ships in English, German, Spanish and French. It follows the active Laravel locale and uses English when neither the active nor the host fallback locale provides a string. Override individual strings in `lang/vendor/glance/{locale}/dashboard.php`. PHP's Intl extension provides locale-aware number formatting when available.

## Development

- [Developer setup and Laradigi integration](docs/development.md)
- [Product principles and defaults](docs/product-principles.md)
- [Architecture and configuration reference](docs/architecture.md)
- [Roadmap and open design decisions](docs/roadmap.md)

From this checkout, run:

```sh
composer install
composer test
```
