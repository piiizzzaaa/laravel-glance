# Development and handover

Laravel Glance is a Composer library for Laravel applications. The Köln Digitalisate portal (Laradigi) is the integration playground. The package uses the MIT license and currently targets Laravel 13 and PHP 8.3 or later. Laradigi requires PHP 8.4 or later.

## Run the package tests

From the Glance checkout:

```sh
composer install
composer test
composer validate --strict
```

Orchestra Testbench boots a Laravel application for the package tests. These cover the default disabled recording state and the dispatch of a custom event once recording is enabled. Testbench registers the provider directly for these tests. Verify Composer Package Discovery from a host application when changing the package metadata or service provider.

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
4. Sign in with an existing CMS admin account and open **Glance** from the CMS menu. The default path is `/glance`.

This workflow depends on both checkouts. The Composer path dependency is intended for `testbench`. Use a released package version for deployments when one is available. The preview and custom-event configuration switches are independent.

With the symlink, edits to existing PHP classes and Blade views normally appear on reload. Regenerate Composer metadata if package requirements or discovery metadata change. Regenerate the autoloader if classes move or an authoritative classmap is in use. Reload Octane workers if the app runs under Octane.

## Verify the host integration

Run these commands from the host application:

```sh
composer show piiizzzaaa/laravel-glance
php artisan route:list --name=glance.preview -v
GLANCE_PATH=admin/analytics php artisan route:list --name=glance.preview -v
```

Run the temporary path check with configuration and route caches cleared. If the host uses caches, rebuild them after configuring the permanent path. Verify that the CMS link uses the named route, a guest is redirected to login, a signed-in non-admin is denied, and a CMS admin can open the page. Verify the default and custom paths after changes to routing.

## Troubleshooting

| Symptom | Check |
| --- | --- |
| Composer cannot find the package | Confirm the sibling checkout and run Composer from `laradigi/digitalisate`. |
| The Glance command or route is missing | Check the package installation and Package Discovery. For the route, also check `GLANCE_PREVIEW_ENABLED` and refresh the host's caches. |
| The CMS link is missing | Confirm the named route is registered and the signed-in user passes the `viewGlance` gate. |
| The preview navigates to login | Open it using the same host and port as the signed-in Laradigi session. |
| The page still uses the old URL | Check `glance.path` and regenerate configuration and route caches. Reload Octane workers if applicable. |
| The page has no traffic metrics | The preview currently displays integration status. Event storage and metric queries are planned. |

If you need to publish the package configuration, run `php artisan glance:install` in the host app. It preserves any existing `config/glance.php`.
