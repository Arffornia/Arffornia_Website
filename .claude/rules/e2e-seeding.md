---
paths:
  - "e2e/**"
  - "database/seeders/**"
  - "database/factories/**"
  - "routes/**"
---

# E2E login and seeding

- Playwright logs in through `/_e2e/login/{name}`, registered only when `APP_ENV=testing` and `E2E_LOGIN=true` (`e2e/serve.sh`). The seeded admin is `E2E_Admin`.
- Staging is seeded with `E2ESeeder` when its database is empty; `StagingDemoSeeder` then gives those players demo
  names and real skin UUIDs (`php artisan db:seed --class='Database\Seeders\StagingDemoSeeder' --force`, idempotent,
  refused in production). The E2E suite keeps the `E2E_*` names: never rename them in `E2ESeeder`.
