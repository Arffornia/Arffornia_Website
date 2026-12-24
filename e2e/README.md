# End-to-end tests (Playwright)

Browser tests for the main website journeys. `playwright.config.ts` starts the app with `serve.sh`:
a fresh SQLite database (`database/e2e.sqlite`), the deterministic `Database\Seeders\E2ESeeder`, and
`php artisan serve` on port 8001.

```bash
npm run build                                   # frontend assets (from the repo root)
npm ci --prefix e2e
npx --prefix e2e playwright install chromium    # once
cd e2e && npx playwright test
```

Set `E2E_BASE_URL` to run against an already running instance (for example docker compose).
Set `E2E_SKIP_PROOF=1` to skip the slow `redesign2-proof`, `polish-proof` and `admin-proof` specs (CI does so on pull requests; main and the nightly run include them).

CI splits the suite over three jobs (`--shard=n/3`), each with its own server and database, so a spec file must not rely on
data left by another file. One job runs one file at a time. When the slowest shard gets close to 15 minutes, add a shard to the
matrix in `.github/workflows/e2e.yml`. To replay a CI shard locally: `npx playwright test --shard=2/3`.

Covered: anonymous browsing (home podium, profile, news, rules, shop, progression, vote), the login redirect,
admin access denied. Next (issue #67): a testing-only login route, shop purchase, vote, stages editor and
admin journeys, and an axe accessibility check.

`tests/journeys.spec.ts` walks the public pages (and the admin pages for the admin) as guest, player and admin, in FR and
EN, at 1280px and 400px: no uncaught script error, no sideways scroll, header on one line. With `E2E_SMOKE_DIR` set it
keeps a full-page screenshot of each page; CI sets it and uploads the `visual-smoke-<shard>` artifacts. `/_e2e/boom` (testing
only) throws, to check the branded 500 page.
