# Development and handover

Laravel Glance is a Composer library for Laravel applications. The Köln Digitalisate portal (Laradigi) is the integration playground. The package uses the MIT license and currently targets Laravel 13 and PHP 8.3 or later. Laradigi requires PHP 8.4 or later.

## Run the package tests

From the Glance checkout:

```sh
composer install
composer test
composer validate --strict
```

Orchestra Testbench boots a Laravel application for the package tests. These cover route inclusion and exclusion, the page-view response filter, Redis failure during capture, custom events, and safe replay of a database batch. Testbench registers the provider directly for these tests. Verify Composer Package Discovery from a host application when changing the package metadata or service provider.

## Work with Laradigi

For the development setup, use two sibling checkouts:

```text
workspace/
├── laravel-glance/
└── laradigi/
    └── digitalisate/
```

1. Use Laradigi's `testbench` branch and start from its usual local development environment.
2. Run `composer install` from `laradigi/digitalisate`. Its Composer path repository points to `../../laravel-glance` and uses a symlink.
3. Set `GLANCE_PREVIEW_ENABLED=true` in `laradigi/digitalisate/.env`. Optionally set `GLANCE_PATH=admin/analytics` to change the URL.
4. Set `GLANCE_ENABLED=true` and `GLANCE_REDIS_CONNECTION=glance` in the same file. Start Redis, run `php artisan migrate`, and start `php artisan glance:work --watch` from `laradigi/digitalisate`.
5. Visit the portal home page. Sign in with an existing CMS admin account and open **Glance** from the CMS menu. The default path is `/glance`. The count updates after the worker flushes and the page is refreshed.

This workflow depends on both checkouts. The Composer path dependency is intended for `testbench`. Use a released package version for deployments when one is available. The preview and custom-event configuration switches are independent.

With the symlink, edits to existing PHP classes and Blade views normally appear on reload. Regenerate Composer metadata if package requirements or discovery metadata change. Regenerate the autoloader if classes move or an authoritative classmap is in use. Reload Octane workers if the app runs under Octane.

## Verify the host integration

Run these commands from the host application:

```sh
composer show piiizzzaaa/laravel-glance
php artisan glance:routes
php artisan route:list --name=glance.preview -v
GLANCE_PATH=admin/analytics php artisan route:list --name=glance.preview -v
```

Run the temporary path check with configuration and route caches cleared. If the host uses caches, rebuild them after configuring the permanent path. Verify that the CMS link uses the named route, a guest is redirected to login, a signed-in non-admin is denied, and a CMS admin can open the page. Verify the default and custom paths after changes to routing.

After editing the [inclusion and exclusion rules](../README.md#include-or-exclude-routes-and-groups), check an included public route, an excluded route and the dashboard itself with `glance:routes`. In Laradigi, `/cms` and `/cms/browse` are useful checks for a path exclusion. Visit an eligible route and refresh the dashboard after the worker flushes. The command reports eligibility before a request. Counting also depends on the response being successful HTML.

To verify route reports, select a group in the overview and check both the timeline and the top-five ranking. Open **All routes** and expand a registered URI template such as `/view/{retro_id}` to check its recorded paths. Search by route name or concrete path within the current date and group filters. If a concrete path is missing, check `page_view_target_parameters` and make an eligible request after enabling its parameter. Use `glance:routes` to see excluded routes and their reasons.

## Local performance check

On 2026-12-07, the Laradigi `/disclaimer` route was measured over localhost with two PHP development servers, local Redis, in-memory sessions and cache, and Pulse disabled. After warm-up, 120 sequential requests per setting were interleaved. The enabled server used a separate Redis prefix for the benchmark counters.

| Collection | Median | p95 |
|---|---:|---:|
| Disabled | 51.74 ms | 54.95 ms |
| Enabled | 52.74 ms | 55.87 ms |

These are end-to-end response times for one route on the development machine. Test representative routes and concurrency separately to estimate production overhead.

## Worker recovery smoke test

Use an isolated Redis instance and database. Queue page views and events while the database is stopped, then verify both processing batches remain in Redis. Restart the database and compare the persisted route, target, query, dimension and event totals with the submitted counts. To exercise duplicate delivery, commit a claimed batch, restart the worker before acknowledging it, and verify that the total stays unchanged. Stop Redis while the worker is running, verify that a tracked HTML response still succeeds, then restart Redis and verify that the existing worker persists a new view.

The local MySQL 8.4 test buffered 10,000 page views across 2,000 concrete targets and 1,000 events from four producers. The worker persisted the expected totals after MySQL restarted and resumed after a later Redis restart. This test exercises the ingestion path. Request latency still needs measurement under representative HTTP traffic.

## Troubleshooting

| Symptom | Check |
| --- | --- |
| Composer cannot find the package | Confirm the sibling checkout and run Composer from `laradigi/digitalisate`. |
| The Glance command or route is missing | Check the package installation and Package Discovery. For the route, also check `GLANCE_PREVIEW_ENABLED` and refresh the host's caches. |
| The CMS link is missing | Confirm the named route is registered and the signed-in user passes the `viewGlance` gate. |
| The preview navigates to login | Open it using the same host and port as the signed-in Laradigi session. |
| The page still uses the old URL | Check `glance.path` and regenerate configuration and route caches. Reload Octane workers if applicable. |
| The page-view counter is blank or stays at zero | Check the migration, recording switch and Redis connection. Confirm the route is eligible with `php artisan glance:routes` and that `glance:work` is running successfully. |
| An included route is still skipped | Check for a matching exclusion by name, path or group. Use the group ID from config and refresh any configuration cache. |

If you need to publish the package configuration, run `php artisan glance:install` in the host app. It preserves any existing `config/glance.php`.
