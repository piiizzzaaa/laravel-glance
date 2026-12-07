# Roadmap

The [product principles](product-principles.md) guide setup defaults, built-in groups for Laravel packages, and localization.

## Current baseline

Glance can be discovered as a Laravel package, publish configuration and count configured custom events. In Laradigi's `testbench` setup, the homepage and search use Glance's page-view middleware, and the viewer reports PDF download starts. Redis buffers the counts. The worker persists daily aggregates for the access-controlled dashboard.

## Next development milestone

1. **Define the event data Glance may accept.** Specify the event envelope, normalized paths and referrers, property limits, and how to keep sensitive URLs and other personal data out of analytics. Decide which timestamp and counting semantics the worker and dashboard share.
2. **Exercise ingestion under load.** Test page-view and custom-event batch processing and agree on behavior when Redis or the database is unavailable, when backlogs grow, when workers restart, and when delivery is repeated. Benchmark the host with and without collection before claiming latency targets.
3. **Persist and query aggregates.** Start with a time series and top pages, then support referrers, browser, OS, device type and custom events. Decide how to count unique visitors across time windows, limit high-cardinality dimensions and expire data. Validate the selected database engines against the real queries.
4. **Develop the default dashboard.** Build on the time series and custom-event counts with top pages and built-in reporting groups for Pulse and Filament. Ship the interface in English, German, Spanish and French. Use English as the source language and package fallback. Keep the host-configured base path, named routes and authorization. Choose the UI integration after testing it against Laradigi's Laravel 13 and Livewire 4 stack.

## MVP scope

The initial product scope is page views, unique visitors, visited pages, referrers, browser, OS and device type, custom events and trends over time. Later candidates include geography, sessions, entry and exit pages, navigation paths, bot filtering and multiple installations.

Use Laradigi to test ordinary page loads, search, Livewire navigation and prefetch, IIIF viewer activity and PDF downloads. Decide what counts as a page view when the browser serves a navigation from cache or prefetches it. JavaScript is optional in the design.

## Performance and privacy targets

The working design aims for zero SQL queries in the tracked request, at most one Redis operation per recorded request and graceful degradation during Redis failures. Earlier latency targets were below 1 ms additional p95 latency and below 2 ms additional p99 latency. These figures are goals pending benchmarks on representative traffic.

Aim for cookie-free analytics and avoid durable storage of raw IP addresses. Before implementing unique visitors, specify the data used to derive identifiers, how long any identifying material persists, how counts behave across time windows, and how deletion and retention work. Validate privacy assumptions against the actual data flow.
