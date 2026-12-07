# Package architecture

Glance is installed into a Laravel host through Composer. Keep the package independent of host models, routes, databases and UI. Laradigi owns its CMS menu entry and its decision about who may view Glance.

## Current entry points

| Responsibility | Location |
| --- | --- |
| Composer package, namespace and provider discovery | [composer.json](../composer.json) |
| Merge config, bind the service, load preview resources and register the install command | [GlanceServiceProvider](../src/GlanceServiceProvider.php) |
| Publish host configuration with `glance:install` | [InstallCommand](../src/Console/InstallCommand.php) |
| Record a custom event through Laravel's event dispatcher | [Glance service](../src/Glance.php), [facade](../src/Facades/Glance.php), [event](../src/Events/AnalyticsEvent.php) |
| Count named routes, buffer totals and persist a batch | [middleware](../src/Http/RecordPageView.php), [Redis buffer](../src/PageViews/PageViewBuffer.php), [aggregate store](../src/PageViews/PageViewStore.php), [worker](../src/Console/WorkCommand.php) |
| Preview route and rendering | [routes/web.php](../routes/web.php), [PreviewController](../src/Http/PreviewController.php), [Blade view](../resources/views/preview.blade.php) |
| Package defaults and runtime tests | [config/glance.php](../config/glance.php), [GlanceTest](../tests/GlanceTest.php) |

## Host configuration

| Environment variable | Config key | Default | Effect |
| --- | --- | --- | --- |
| `GLANCE_ENABLED` | `glance.enabled` | `false` | Enables custom-event dispatch and page-view collection. |
| `GLANCE_PREVIEW_ENABLED` | `glance.preview_enabled` | `false` | Loads the preview route and views. |
| `GLANCE_PATH` | `glance.path` | `glance` | Mounts the preview at a path such as `/glance` or `/admin/analytics`. |
| `GLANCE_REDIS_CONNECTION` | `glance.redis_connection` | `default` | Selects a named Laravel Redis connection. |
| `GLANCE_REDIS_PREFIX` | `glance.redis_prefix` | `glance` | Separates buffers for Glance installations with otherwise shared Redis key prefixes. |
| Set in host config | `glance.route_groups` | `[]` | Defines dashboard groups as labels mapped to lists of route names or wildcard patterns. |

Laravel merges package defaults with host configuration under `glance`. The host may publish and edit `config/glance.php`; without publishing, environment values are read through the package defaults. Change environment settings before rebuilding config and route caches. Use `route('glance.preview')` for links once the preview route is registered.

The preview route uses Laravel's `web` and `auth` middleware and requires the `viewGlance` gate. The host defines that gate. Laradigi grants it to CMS admins.

## Event contract

```php
use Piiizzzaaa\Glance\Facades\Glance;

Glance::record('download', ['format' => 'pdf']);
```

When recording is enabled, the service dispatches an `AnalyticsEvent` with the event name and property array using Laravel's synchronous dispatcher. A host may listen to the event with Laravel's event system. The service currently performs no storage or aggregation, and no package listener consumes it. Keep event names and dimensions deliberate as the ingestion pipeline evolves. Avoid sending personal data or secrets in event properties.

## Page-view ingestion

For a successful HTML GET on a named route with `glance.pageview`, the middleware increments one Redis hash field identified by calendar day and route name. The worker atomically detaches the pending hash into a processing hash, writes the counts and batch ID in one database transaction, and removes that Redis batch after commit. If the worker retries a committed batch, its stored ID prevents a second increment. Redis persistence controls whether buffered counts survive a Redis restart.

The preview sums today's stored counters in the application's timezone. It assigns each route to the first matching configured dashboard group, and includes unmatched counts in the total. Grouping happens at read time. Retention for batch receipts and aggregates, benchmarks and additional database validation remain open. [Roadmap](roadmap.md)
