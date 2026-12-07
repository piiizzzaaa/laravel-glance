# Roadmap

The [product principles](product-principles.md) guide setup defaults, built-in groups for Laravel packages, and localization.

## Current baseline

Glance can be discovered as a Laravel package, publish configuration and count configured custom events. It collects coarse traffic dimensions such as browser, operating system, device, referrer hostname, source channel and language. The route directory shows concrete public paths and recently observed page titles. Laradigi reports its active color theme as a custom dimension and the viewer reports PDF download starts. Redis buffers the observations. The worker persists daily aggregates and the latest titles for the access-controlled dashboard.

## Next development milestone

1. **Define the event data Glance may accept.** Specify the event envelope, normalized paths and referrers, property limits, and how to keep sensitive URLs and other personal data out of analytics. Decide which timestamp and counting semantics the worker and dashboard share.
2. **Exercise ingestion under load.** Test page-view and custom-event batch processing and agree on behavior when Redis or the database is unavailable, when backlogs grow, when workers restart, and when delivery is repeated. Benchmark the host with and without collection before claiming latency targets.
3. **Extend and verify aggregates.** Daily retention is available through `glance:prune`. Decide whether unique visitors belong in the release and specify how to count them across time windows. Verify high-cardinality safeguards and validate the selected database engines against representative queries.
4. **Develop the default dashboard.** Build on automatic public route collection, the time series, top pages, the route directory, custom-event counts, the localized interface and built-in groups for Pulse and Filament. Verify the onboarding flow against typical Laravel apps. Keep the host-configured base path, named routes and authorization.

## MVP scope

The initial product scope is page views, unique visitors, visited pages, referrers, browser, OS and device type, custom events and trends over time. Later candidates include geography, sessions, entry and exit pages, navigation paths, bot filtering and multiple installations.

Use Laradigi to test ordinary page loads, search, IIIF viewer activity and PDF downloads. The server-side definition excludes Livewire navigations and tagged prefetches, and cached navigations may leave no server request. A future client signal could measure completed Livewire navigations. JavaScript is optional in the design.

## Performance and privacy targets

The working design aims for zero SQL queries in the tracked request, at most one Redis operation per recorded request and graceful degradation during Redis failures. Earlier latency targets were below 1 ms additional p95 latency and below 2 ms additional p99 latency. These figures are goals pending benchmarks on representative traffic.

Aim for cookie-free analytics and avoid durable storage of raw IP addresses. Before implementing unique visitors, specify the data used to derive identifiers, how long any identifying material persists, how counts behave across time windows, and how deletion and retention work. Validate privacy assumptions against the actual data flow.
