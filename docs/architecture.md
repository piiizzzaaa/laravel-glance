# Package architecture

Glance is installed into a Laravel host through Composer. Keep the package independent of host models, routes, databases and UI. Laradigi owns its CMS menu entry and its decision about who may view Glance.

## Current entry points

| Responsibility | Location |
| --- | --- |
| Composer package, namespace and provider discovery | [composer.json](../composer.json) |
| Merge config, bind the service, load preview resources and register the install command | [GlanceServiceProvider](../src/GlanceServiceProvider.php) |
| Publish host configuration with `glance:install` | [InstallCommand](../src/Console/InstallCommand.php) |
| Record a custom event through Laravel's event dispatcher | [Glance service](../src/Glance.php), [facade](../src/Facades/Glance.php), [event](../src/Events/AnalyticsEvent.php) |
| Preview route and rendering | [routes/web.php](../routes/web.php), [PreviewController](../src/Http/PreviewController.php), [Blade view](../resources/views/preview.blade.php) |
| Package defaults and runtime tests | [config/glance.php](../config/glance.php), [GlanceTest](../tests/GlanceTest.php) |

## Host configuration

| Environment variable | Config key | Default | Effect |
| --- | --- | --- | --- |
| `GLANCE_ENABLED` | `glance.enabled` | `false` | Allows the service to dispatch custom events. |
| `GLANCE_PREVIEW_ENABLED` | `glance.preview_enabled` | `false` | Loads the preview route and views. |
| `GLANCE_PATH` | `glance.path` | `glance` | Mounts the preview at a path such as `/glance` or `/admin/analytics`. |

Laravel merges package defaults with host configuration under `glance`. The host may publish and edit `config/glance.php`; without publishing, environment values are read through the package defaults. Change environment settings before rebuilding config and route caches. Use `route('glance.preview')` for links once the preview route is registered.

The preview route uses Laravel's `web` and `auth` middleware and requires the `viewGlance` gate. The host defines that gate. Laradigi grants it to CMS admins.

## Event contract

```php
use Piiizzzaaa\Glance\Facades\Glance;

Glance::record('download', ['format' => 'pdf']);
```

When recording is enabled, the service dispatches an `AnalyticsEvent` with the event name and property array using Laravel's synchronous dispatcher. A host may listen to the event with Laravel's event system. The service currently performs no storage or aggregation, and no package listener consumes it. Keep event names and dimensions deliberate as the ingestion pipeline evolves. Avoid sending personal data or secrets in event properties.

## Decisions for the ingestion work

Keep the request path small. The planned flow starts with server-side collection, buffers with Redis, processes in batches and stores aggregates for the dashboard. Treat the choice of Redis data structure, delivery guarantees, schemas, retention, unique-visitor method and supported database engines as design work. The roadmap records the acceptance questions for that work. [Roadmap](roadmap.md)
