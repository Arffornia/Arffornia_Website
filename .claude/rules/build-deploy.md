---
paths:
  - "composer.json"
  - "composer.lock"
  - "prod.Dockerfile"
  - "nginx.Dockerfile"
  - ".docker/**"
  - ".github/workflows/**"
  - "config/**"
  - "phpstan.neon"
  - "phpstan-baseline.neon"
  - "charts/**"
  - "app/Metrics/**"
  - "bootstrap/**"
---

# Build, runtime images, config and CI gates

- The lock is resolved for PHP 8.5 (`config.platform.php`). Bump it together with the runtime image
  (`prod.Dockerfile`) and the CI `php-version` (`ci.yml`, `e2e.yml`).
- Cache and session cookie prefixes keep the Laravel 12 formula in `config/` on purpose: the Laravel 13
  skeleton default would log everyone out and orphan cache keys. Do not "sync" them with the skeleton.
- OPcache is built into PHP 8.5; do not add it to `docker-php-ext-install`.
- Production images are built with `composer install --no-dev`: faker, ignition, phpunit are absent, so
  seeders that use factories do not run in prod.
- `arffornia/minecraft-oauth` is required as `dev-main` (fork of an abandoned package).
- Launcher images are stored on the php container's local disk (not shared with nginx, not persistent).
- Metrics (`app/Metrics`): `/_internal/metrics` is served only by the second nginx listener (`METRICS_PORT`, Service port `metrics`), never by the gateway-routed `http` port: the route 404s without the FastCGI parameter `METRICS_LISTENER`. HTTP counters and latency buckets are upserted into `metric_counters` after the response (`RecordHttpMetrics`), by route group (`HttpMetrics::groupFor`); reward, vote and progression figures are counted from their tables at scrape time. Add a route prefix to `groupFor` when a new area needs its own series.
- phpstan is gated in CI against `phpstan-baseline.neon`: do not add errors, and shrink the baseline when you fix some. Pint is gated on the files a PR changes.
