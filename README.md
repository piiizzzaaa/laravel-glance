# Laravel Glance

<img src="glance.png" alt="Laravel Glance logo" width="120">

Glance is a lightweight, privacy-conscious web analytics package for Laravel. It records server-side page views on selected routes, shows a daily total, and exposes an API for custom events.

## Local installation

The package targets Laravel 13 and PHP 8.3 or later. To install it into a Laravel application next to this checkout, run the following from the application's root. Adjust the path to match your checkout.

```sh
composer config repositories.glance path ../laravel-glance
composer require piiizzzaaa/laravel-glance:dev-main
php artisan glance:install
```

Laravel registers the service provider through package discovery. The install command publishes `config/glance.php` and preserves any existing config file.

Set `GLANCE_ENABLED=true` in the application's environment to enable custom events. Rebuild the application's configuration cache after changing the value if configuration is cached.

```php
use Piiizzzaaa\Glance\Facades\Glance;

Glance::record('download', ['format' => 'pdf']);
```

The call dispatches an `AnalyticsEvent` through Laravel's event dispatcher when enabled. To count an event and show it on the dashboard, give it a label under `events` in the host application's `config/glance.php`:

```php
'events' => [
    'pdf.download_started' => 'PDF downloads started',
],
```

Run the package migrations and `glance:work` to persist daily totals. Glance aggregates the configured event names. Event properties remain available to Laravel listeners.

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
    ],
],
```

Send a non-negative integer in the named event property. `max` caps accepted values in their original unit. `divisor` converts them to the display unit. Glance stores daily bucket counts and shows estimated upper bounds for the median and p95. Run the new migration and restart the worker before sending measured events.

## Page views

Run `php artisan migrate` to create the Glance aggregate tables. Configure a Redis connection in the host, set `GLANCE_REDIS_CONNECTION` to its name if it is different from `default`, and enable recording with `GLANCE_ENABLED=true`. Prefer a connection with short connection and read timeouts for request capture.

For a local Redis instance, follow the [Redis installation guide](https://redis.io/docs/latest/operate/oss_and_stack/install/install-stack/).

Glance automatically considers named GET routes in Laravel's `web` group once recording is enabled. It counts successful HTML responses and skips requests marked for prefetching or prerendering. Common internal route names and paths, routes using the standard authentication or authorization middleware, and routes outside the web group are excluded from automatic capture.

Run `php artisan glance:routes` to see eligibility, reporting groups, and the reason a route is skipped.

Set `GLANCE_PAGE_VIEW_MODE=manual` to collect only explicitly included routes. Set this before upgrading an active installation if you want to keep its existing explicit route selection. Add the `glance.pageview` middleware to an individual route or Laravel route group to opt in explicitly. For example:

```php
Route::get('/', HomeController::class)->middleware('glance.pageview')->name('home');
```

Run `php artisan glance:work` to persist a buffered batch. For local development, `php artisan glance:work --watch` checks for new counts every five seconds. The preview shows today's persisted total in the app's timezone. Collection contributes only the calendar day and route name to the buffer. A request continues if its Redis write fails, and that page view is skipped.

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

The rules apply to incoming requests. Previously collected totals remain visible. Refresh any host configuration cache after changing the rules, then inspect the selection with `php artisan glance:routes`.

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

The seven-day chart includes today and shows zero for dates without page views. Its route group filter uses the same grouping rules as the daily summary.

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
