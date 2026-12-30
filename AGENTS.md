# AGENTS.md

Guide for AI agents and newcomers working on the Arffornia website.

## Purpose

Laravel 13 monolith (PHP 8.5): public site, admin panel and the central REST API of Arffornia (players,
progression, teams, shop, votes). Consumers: the NeoForge mod (`Arffornia_Mods`), the Velocity proxy
(`Arffornia_Proxy`) and the launcher (`Arffornia_Launcher_V.5.2`). Changing an API response shape or the
`pending_rewards` table breaks them.

## Repo map

| Path | What |
|---|---|
| `routes/web.php`, `routes/api.php` | Web pages and `/api` routes (role middleware `anyRole`/`allRole`) |
| `app/Http/Controllers/` | Controllers (`PlayerGraphController`, `MilestoneDetailsController`, `GameMilestoneEditController` serve the old progression routes the mod still calls) |
| `app/Http/Requests`, `app/Http/Resources` | FormRequests and API Resources; new endpoints validate and shape responses there |
| `app/Services/`, `app/Repositories/` | Business logic and Eloquent queries (Controller -> Service -> Repository) |
| `app/Models/` | Eloquent models; roles are a comma-separated string (`role` on `User`, `roles` on `ServiceAccount`), read through `Concerns\HasRoles` |
| `app/Progression`, `app/Achievements`, `app/Rewards`, `app/Economy`, `app/Cosmetics`, `app/Paths`, `app/Payments` | Domain modules (specs 017-019, 024, 027) |
| `app/Http/Middleware/CheckAnyRole.php` | Role checks |
| `app/Console/Commands/SyncServiceAccounts.php` | Syncs `SVC_ACCOUNT_*` env vars into `service_accounts` |
| `database/migrations`, `database/factories`, `database/seeders` | Schema, factories, demo seed |
| `resources/views`, `resources/js`, `resources/css`, `public/css`, `public/js` | Blade views and frontend (Vite 8) |
| `lang/{en,fr}/` | PHP array lang files |
| `packages/progression-graph` | Progression graph viewer in TypeScript, shared with the game and the launcher (spec 018); see its README |
| `config/` | Laravel config (`app.php` has Azure OAuth, `voting.php` vote sites, `site.php`) |
| `tests/Feature`, `tests/Unit`, `e2e/` | PHPUnit 13, Playwright |
| `prod.Dockerfile`, `nginx.Dockerfile`, `.docker/` | php-fpm and nginx images |
| `charts/arffornia-website` | Helm chart (php-fpm + nginx in one pod) |
| `.github/workflows` | CI, image build (`latest` for prod), preview images (`main`, `pr-<n>-<sha7>` for staging and playtest slots), Helm publish, E2E, Trivy |

## Commands

```bash
make check     # composer validate + i18n lint + npm run build + JS typecheck and tests + phpunit
nix develop -c make check   # same, with the PHP and Node versions of CI
make test      # vendor/bin/phpunit (sqlite :memory:)
make build     # npm run build
make lint      # composer validate + i18n lint (scripts/lint-i18n.php)
make fmt       # pint (CI runs pint --test on the whole repository)
make phpstan   # larastan level 5 (gating in CI, errors baselined in phpstan-baseline.neon)
make tokens    # refresh public/css/tokens.css from Arffornia_Assets
php artisan serve
php artisan route:list --path=api
```

## Conventions

- English for code, comments, docs, commits, issues and PRs.
- Player-facing text goes through Laravel i18n (`lang/{en,fr}/<group>.php`, `__('group.key')`, both locales);
  never hardcode it. Details: `.claude/rules/i18n.md`.
- Conventional Commits (`fix(shop): ...`). Branches `fix/<slug>`, `security/<slug>`, `test/<slug>`, `ci/<slug>`, `docs/<slug>`.
- One PR per issue, `Closes #n`. PR body: What / Why / How it was tested / Risk & revert.
- Keep the layering: controllers stay thin, logic in services, queries in repositories.
- Behaviour changes need an issue. Design choices are for the maintainer (label `needs-decision`).
- Player progression is keyed by milestone **key**, never row id.

## Hard rules

- Never commit secrets or `.env` files. Config values come from env vars (ConfigMap + Vault in prod).
- Never replace the owner's libraries (Nexus_*, launcher modules) with third-party ones.
- Agents may merge their own PR after green CI and an `/arffornia:review` stamp (owner decision 2026-11-07, docs/decisions/log.md). Tags, releases and production changes are the owner's.
- Owner decisions: docs/decisions/log.md in Arffornia/docs.
- Never put exploit details for unfixed weaknesses in public issues or PRs.
- Do not change the JSON shape of API responses used by the mod, proxy or launcher without a ticket.
- Money and Arffs change only through `App\Economy\Wallet`; never write `users.money` directly.
- phpstan is gated against `phpstan-baseline.neon` (never add errors); Pint is gated on the whole repository.

## Testing strategy

- Feature tests with `RefreshDatabase` on sqlite `:memory:` (configured in `phpunit.xml`).
- API contract tests: status code, JSON shape and role matrix for each route the mod, proxy and launcher use.
- Use factories (`database/factories`); add missing ones rather than inserting rows by hand.
- Mock external HTTP with `Http::fake()` and bind fakes for `MinecraftOauth`; Stripe is faked at the SDK HTTP client.
- E2E: Playwright in `e2e/` (`e2e.yml`). Postgres-only behaviour (row locks, `setval`) should also run against Postgres in CI (planned).

## Gotchas

Topic gotchas live in path-scoped rules, loaded when you touch matching files:

| File | Topic |
|---|---|
| `.claude/rules/build-deploy.md` | PHP lock, cookie prefixes, images, OPcache, metrics listener, phpstan |
| `.claude/rules/progression.md` | Progression model, in-game viewer, editor, tutorial funnel, counted completions |
| `.claude/rules/rewards-economy.md` | Rewards API, achievements, Arffs ledger, cosmetics, player paths, Stripe |
| `.claude/rules/frontend-design.md` | Design system, toasts, player skins, navbar, error pages, home hero and motion, tokens |
| `.claude/rules/content-data.md` | Item icons and names, news, `/mods` snapshot, profile |
| `.claude/rules/e2e-seeding.md` | E2E login, staging seeders |
| `.claude/rules/i18n.md` | Lang files, locale middleware, French DB columns, i18n lint |

## Related repos

`Arffornia_Mods` (NeoForge mod), `Arffornia_Proxy` (Velocity), `Arffornia_Launcher_V.5.2` (Electron),
`Arffornia_Assets` (tokens, hero loops, cosmetics), `Arffornia_Provisioning` (mod list), `Arffornia/docs` (specs,
progression schema), `minecraft-oauth` (Microsoft login library), `keycloak-theme-arffornia` (infra Keycloak login
theme, not player login), `infra` (Kubernetes/GitOps deployment of this site).

## AI harness

- `CLAUDE.md` imports this file; `.claude/rules/*.md` hold the path-scoped gotchas above.
- End-of-task review: `/arffornia:review` (agent-kit plugin), in the session; no AI review in CI.
