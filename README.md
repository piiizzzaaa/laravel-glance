# Laravel Glance

<img src="glance.png" alt="Laravel Glance logo" width="120">

Glance is a lightweight, privacy-conscious web analytics package for Laravel. This initial version integrates with Laravel's package discovery and exposes an API for custom events. Automatic page views, Redis ingestion, storage, and the dashboard are planned.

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

The call dispatches an `AnalyticsEvent` through Laravel's event dispatcher when enabled. Event storage will be added with the ingestion pipeline.

## Preview

Set `GLANCE_PREVIEW_ENABLED=true` and define a `viewGlance` gate in your application to make `/glance` available to authorized users. The preview reports the package and custom-event status.

Set `GLANCE_PATH=admin/analytics` in your application's environment to mount Glance at `/admin/analytics`. You can also set `path` in the published `config/glance.php`. Choose a path available in your application and rebuild any configuration and route caches after changing it. Use the named route `glance.preview` when linking to the preview.

## Development

- [Developer setup and Laradigi integration](docs/development.md)
- [Architecture and configuration reference](docs/architecture.md)
- [Roadmap and open design decisions](docs/roadmap.md)

From this checkout, run:

```sh
composer install
composer test
```
