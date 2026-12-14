# Package architecture

Glance is installed into a Laravel host through Composer. Keep the package independent of host models, routes, databases and UI. Laradigi owns its CMS menu entry and its decision about who may view Glance.

## Current entry points

| Responsibility | Location |
| --- | --- |
| Composer package, namespace and provider discovery | [composer.json](../composer.json) |
| Merge config, bind the service, load preview resources and register the install command | [GlanceServiceProvider](../src/GlanceServiceProvider.php) |
| Publish host configuration with `glance:install` | [InstallCommand](../src/Console/InstallCommand.php) |
| Record a custom event through Laravel's event dispatcher | [Glance service](../src/Glance.php), [facade](../src/Facades/Glance.php), [event](../src/Events/AnalyticsEvent.php) |
| Count named routes, buffer totals and persist a batch | [middleware](../src/Http/RecordPageView.php), [Redis buffer](../src/Counters/CounterBuffer.php), [counter store](../src/Counters/CounterStore.php), [worker](../src/Console/WorkCommand.php) |
| Preview route and rendering | [routes/web.php](../routes/web.php), [PreviewController](../src/Http/PreviewController.php), [Blade view](../resources/views/preview.blade.php) |
| Package defaults and runtime tests | [config/glance.php](../config/glance.php), [GlanceTest](../tests/GlanceTest.php) |

## Host configuration

| Environment variable | Config key | Default | Effect |
| --- | --- | --- | --- |
| `GLANCE_ENABLED` | `glance.enabled` | `false` | Enables custom-event dispatch and page-view collection. |
| `GLANCE_PAGE_VIEW_MODE` | `glance.page_view_mode` | `automatic` | Considers public web routes automatically. `manual` requires an inclusion rule or explicit middleware. |
| Set in host config | `glance.page_view_include_routes`, `glance.page_view_include_paths`, `glance.page_view_include_groups` | `[]` | When any list is populated, only matching routes and routes with explicit middleware are eligible. |
| Set in host config | `glance.page_view_exclude_routes`, `glance.page_view_exclude_paths`, `glance.page_view_exclude_groups` | `[]` | Excludes by route name, URI template or reporting group ID. Exclusions take precedence. |
| Set in host config | `glance.page_view_dimensions` | Browser, OS, device, referrer, source, browser language and app language | Chooses built-in categories for successful page views. |
| Set in host config | `glance.page_view_target_parameters` | `[]` | Allows public path parameter names to contribute to the exact target counter for specific routes. |
| Set in host config | `glance.custom_page_view_dimensions` | `[]` | Adds allowlisted categorical attributes from host middleware or the browser. |
| Set in host config | `glance.referrer_hosts_per_day` | `100` | Limits distinct referrer hostnames admitted daily. |
| `GLANCE_PREVIEW_ENABLED` | `glance.preview_enabled` | `false` | Loads the preview route and views. |
| `GLANCE_PATH` | `glance.path` | `glance` | Mounts the preview at a path such as `/glance` or `/admin/analytics`. |
| `GLANCE_LOGO_LIGHT`, `GLANCE_LOGO_DARK` | `glance.logo.light`, `glance.logo.dark` | Bundled theme logos | Overrides the navbar logo with a public asset path or image URL for each theme. |
| `GLANCE_REDIS_CONNECTION` | `glance.redis_connection` | `default` | Selects a named Laravel Redis connection. |
| `GLANCE_REDIS_PREFIX` | `glance.redis_prefix` | `glance` | Separates buffers for Glance installations with otherwise shared Redis key prefixes. |
| Set in host config | `glance.route_groups` | `[]` | Defines dashboard groups as IDs mapped to lists of route names or wildcard patterns. |
| Set in host config | `glance.route_group_labels` | `[]` | Maps stable group IDs to display labels or translation keys. |
| Set in host config | `glance.package_groups` | Pulse and Filament enabled | Allows a host to disable the detected built-in reporting group for either integration. |
| Set in host config | `glance.events` | `[]` | Lists event names to count, mapped to dashboard labels. |
| Set in host config | `glance.event_measurements` | `[]` | Defines optional numeric event properties to count in daily buckets. |

Laravel merges package defaults with host configuration under `glance`. The host may publish and edit `config/glance.php`; without publishing, environment values are read through the package defaults. Change environment settings before rebuilding config and route caches. Use `route('glance.preview')` for links once the preview route is registered.

The preview route uses Laravel's `web` and `auth` middleware and requires the `viewGlance` gate. The host defines that gate. Laradigi grants it to CMS admins.

The preview loads its translations from `lang/{locale}/dashboard.php` through Laravel's package namespace. The active application locale controls labels and formatting. Stable group IDs remain in filter URLs and aggregate counts are independent of rendered labels.

## Event contract

```php
use Piiizzzaaa\Glance\Facades\Glance;

Glance::record('download', ['format' => 'pdf']);
```

When recording is enabled, the service dispatches an `AnalyticsEvent` with the event name and property array using Laravel's synchronous dispatcher. For names configured in `glance.events`, the package listener buffers daily occurrence counts in Redis. The worker persists the day, event name and count. Host listeners can still receive event properties. Avoid passing personal data or secrets in those properties.

Configured numeric measurements are rounded up to bounded buckets before Redis. One Redis operation records the event and its measurement buckets. The worker persists both in the same transaction, using its existing batch receipt to prevent replay from counting twice. The dashboard reads bucket counts for the current day in the application timezone. Each percentile is the upper bound of the bucket containing its nearest rank.

## Page-view ingestion

For an eligible successful HTML GET, Glance increments its route counter and independent dimension counters with one Redis operation. Stored dimensions are daily totals per category and value. The design avoids combining those values into a per-visitor profile. The automatic middleware is added to the Laravel `web` group. Explicit `glance.pageview` middleware or a matching inclusion rule can opt a named route in. The inclusion lists also apply outside the web group when configured. All entry points use the same host exclusions and record once when they overlap. `glance:routes` evaluates the same route policy before a request is made. The status and content type are checked when the app returns a response.

Configured browser signals use a short-lived encrypted token carried by `Server-Timing`. A temporary Redis key prevents replays until the token expires. The signal contributes only allowlisted dimension totals. Tokens and replay keys are excluded from the SQL aggregates.

Concrete targets use a daily aggregate keyed by route name and path. Glance uses Laravel's original route parameters before model binding and verifies every present path parameter against the host allowlist. It writes the target and route counters in the same Redis operation and SQL batch transaction. Reporting filters on paths without using request query values.

The worker atomically detaches the pending hash into a processing hash, writes the counts and batch ID in one database transaction, and removes that Redis batch after commit. If the worker retries a committed batch, its stored ID prevents a second increment. Redis persistence controls whether buffered counts survive a Redis restart.

The preview loads daily counters for today and the previous six calendar days in the application's timezone. It assigns each route to the first matching configured dashboard group, includes unmatched counts in the total, and fills missing days with zero. Grouping and the chart filter are applied at read time. Retention for batch receipts and aggregates, benchmarks and additional database validation remain open. [Roadmap](roadmap.md)
