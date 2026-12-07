# Product principles

These are design commitments for Glance. The roadmap tracks when they become available.

## Start with useful defaults

- Ship sensible defaults in the package. Following the standard setup in a typical Laravel app should yield a useful dashboard without asking the developer to configure each route or publish a config file.
- Keep common controls available to the host app after installation. These include the dashboard path and authorization, collection scope, package integrations, reporting groups, and display language.
- Let developers add, override, or disable individual defaults. A small override should preserve the remaining package defaults. Document what the default setup collects and how to opt out.
- Keep reporting groups separate from collection scope. Use safe defaults for public traffic and let the host opt into collecting usage of its internal tools.

## Recognize Laravel packages

- Ship built-in reporting groups for installed Laravel packages, starting with **Laravel Pulse** and **Filament**. A developer should be able to use these groups without listing the package's routes by hand.
- Prefer package identity, named routes and registered panel or route metadata for recognition. Account for customized paths and multiple panels where the installed package exposes that information.
- Keep these integrations optional. Hosts can override or disable the groups. Glance must also work in apps that have neither extension installed.
- Keep internal analytics views, including Glance itself, out of the default collection scope. A package can be recognized and ready to group as soon as the host elects to collect traffic for it.

## Localize from the first dashboard

- Use Laravel's active locale. English (`en`) is the source language and package fallback. Ship German (`de`), Spanish (`es`), and French (`fr`) alongside English from the first release. Hosts can override wording or add locales through Laravel package translations.
- Use translation keys for dashboard labels, built-in group names, validation and status messages. Format dates, numbers, units and plural forms for the active locale.
- Store stable identifiers and numeric values. Resolve labels and formatting at render time so a language change preserves the meaning of filters and historical data. Custom labels can come from the host application.
- Use English as the reference for translation keys. Test that all four launch locales cover the same UI keys. Use the same translation structure for later languages.

[Laravel localization and package overrides](https://laravel.com/docs/13.x/localization)
