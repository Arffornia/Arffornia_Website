# Arffornia Website

Public website and central API of the Arffornia modded Minecraft server. It is a Laravel 13 monolith:
the public site (home, news, rules, profiles, shop, vote, progression graph), the admin panel, and the
REST API used by the NeoForge mod, the Velocity proxy and the launcher. It is the source of truth for
players, progression, teams, shop and votes. Players sign in with Microsoft / Xbox Live; API callers use
Laravel Sanctum bearer tokens. Production runs on Kubernetes (Helm chart in `charts/arffornia-website`).

Architecture docs: https://arffornia.github.io/docs/components/website/

## Requirements

- PHP 8.5 with `pdo_pgsql`, `pdo_sqlite`, `zip`, `mbstring`, `intl` (and `gd` for the upload tests)
- Composer 2
- Node.js 22 LTS and npm (Vite 8 needs Node >= 20.19)
- PostgreSQL in production; SQLite is enough for local work and tests
- Docker (optional, for the compose setups and image builds)

With Nix, `nix develop` opens a shell with the same PHP, Composer and Node versions as CI.

## Quickstart

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
touch database/database.sqlite       # .env.example uses DB_CONNECTION=sqlite
php artisan migrate --seed           # demo data (needs dev dependencies)
npm run build                        # or `npm run dev` for Vite hot reload
php artisan serve
```

Docker alternative (php-fpm + nginx + Vite):

```bash
docker compose -f docker-compose-dev.yaml up --build -d
```

## Commands

| Command | What it does |
|---|---|
| `make check` | What CI runs: `composer validate`, i18n lint, frontend build, JS typecheck and tests, PHPUnit |
| `make test` | PHPUnit |
| `make build` | Frontend build (`npm run build`) |
| `make lint` | `composer validate` + i18n lint (hardcoded text in Blade) |
| `make fmt` / `make pint-test` | Pint fix / check (CI checks the whole repository) |
| `make phpstan` | Larastan level 5 (not part of `check` yet: existing errors) |

## API

All routes are prefixed with `/api`. The source of truth is `routes/api.php` (`php artisan route:list --path=api`).

| Method | Path | Auth | Used by |
|---|---|---|---|
| GET | `best_player_point/{size}`, `best_player_vote/{size}`, `best_player_vote/all-time/{size}` | public | launcher |
| GET | `profile/{playerName}`, `profile/uuid/{playerUuid}` | public (`money` for the player and the game server only) | launcher, mod |
| GET | `stages/player/get/{uuid}`, `milestone/get/{id}`, `progression/datapack` (recipe datapack zip for the mod, ETag = sha256), `progression/{id}` | public | mod |
| GET | `launcherImages` | public | launcher |
| GET | `shop/bestSallers/{size}`, `shop/newest/{size}`, `shop/sales/{size}`, `shop/item/{item}` | public | launcher, site JS |
| POST | `auth/token/svc` | `client_id` + `client_secret` | mod, proxy |
| POST | `auth/token/session` | web session | site JS |
| POST | `auth/token/ms` | Microsoft access token | none known |
| POST | `vote/nuvotifier` | role `nuvotifier_service` | proxy |
| GET | `paths`, `players/{playerUuid}/paths` | public | mod |
| GET | `paths/quests` | role `reward_service` | mod |
| POST | `players/{playerUuid}/paths/active` | the player or the game server | mod |
| POST | `players/{playerUuid}/paths/xp`, `players/{playerUuid}/paths/tutorial` | the game server | mod |
| POST | [`problem-reports`](docs/api/problem-reports.md) | role `reward_service` | mod |
| POST | `player/ensure-exists` | role `admin` or `user_editor` | mod |
| GET | `rewards/pending?player_uuid=` | role `admin` or `reward_service` | mod |
| POST | `rewards/{id}/claim` (header `Idempotency-Key`, body `player_uuid`) | role `admin` or `reward_service` | mod |
| POST | `rewards/day-streak` (body `player_uuid`) | role `admin` or `reward_service` | mod |
| POST | `teams/player/join`, `teams/player/leave`, `teams/disband` | role `admin` or `team_editor` | mod |
| GET/POST | `progression/*`, `milestones/{id}/add-unlock-from-game`, `milestones/{id}/set-requirements`, `milestone-items/move` | role `admin` or `progression_editor` | mod |
| POST/PUT | `progression/drafts*` (spec 017 and the spec 019 editor), `launcherImages/{id}/toggle-prod` | role `admin` | admin panel, progression editor |

Get a service token:

```sh
curl -X POST http://localhost:8000/api/auth/token/svc \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"client_id": "svc_example", "client_secret": "<secret>"}'
```

### Rewards

Shop purchases, votes and the daily login streak queue rows in `pending_rewards`. Each row carries typed
`contents`, never commands: `item` (`item`, `count`), `permission` (LuckPerms `node`, `value`), `rank` (LuckPerms
`group`), `lucky_box` (`box`, `count`; a loot table the game server owns), `key` (`crate`, `count`), `currency` (`amount`), `cosmetic` (`key`). The types are listed in
`App\Rewards\RewardCatalog`; a new type (pets, cosmetics) is one class there plus its handler in the mod.

The game server lists a player's rewards, then claims each one with a random `Idempotency-Key` before delivering
it (claim, then deliver: at most once). Repeating a claim with the same key answers `200` with `status: replayed`,
so the game server reuses a key until the claim succeeds; another key gets `409`. The game server enforces its own
allow-lists for permission prefixes and rank groups.

Rewards stored before typed contents were converted by `php artisan rewards:convert-legacy` (run by a migration;
`--dry-run` reports only). Known `give`, `lp user ... permission set` and `lp user ... parent add` commands become
entries, `say`/`tellraw` are dropped, and anything else puts the reward `on_hold` with a `hold_reason` (or leaves a
shop item without `contents`, so it cannot be bought). Each held reward is logged; release one with
`php artisan rewards:release <id> '<contents JSON>'`. The legacy `commands` column is still written for game
servers on a mod version that reads it over JDBC; it goes away once they are updated.

## Importing a generated progression

The generator of Arffornia/docs (`make progression-generate DUMP=<dump dir>`) writes a draft snapshot to
`/tmp/arffornia-proposal.json`. Load it into the admin editor's draft, without publishing:

```bash
php artisan progression:import-draft /tmp/arffornia-proposal.json [--user=<admin id or player name>]
```

It replaces the open draft (or opens one), prints the editor checks (errors, warnings, notes) and touches only
`progression_drafts`: the live tables, the mod and the published model change when an admin publishes from
`/admin/progression` (Review and publish). The editor's **Import JSON** button does the same from a browser.
To publish that draft without a browser, on staging through `kubectl exec`:

```bash
php artisan progression:publish-draft --note="<why>" [--user=<admin id or player name>] [--dry-run] [--force-warnings]
```

It runs the editor's Publish path (`DraftPublisher`: same checks, transaction, snapshot, history entry) and
prints the checks and the editor's Changes list against the published version. Errors refuse it; warnings
refuse it unless `--force-warnings` is passed. `--dry-run` prints and publishes nothing. The history entry
reads `version <n> via cli` and names `--user` when given. With `APP_ENV=production` it refuses unless
`--allow-production` is passed: publishing production stays a human decision.

`tests/Feature/Progression/GeneratedSnapshotImportTest.php` imports a real generated snapshot; refresh its
fixture and `resources/schemas/progression-model.schema.json` when the docs schema changes.

Streak and vote rewards are set in `config/rewards.php` (`REWARDS_STREAK_TIMEZONE`, default `Europe/Paris`).

### Before the first player joins

`php artisan opening:check` walks everything a site needs in its database and settings (tables, the game server's
account, stage 1, the goals of the configured pack, cosmetics, quests, achievements, kits, an admin, news...), says what
is missing and how to fix it, and exits with 1 when something would stop a player. It only reads.
`php artisan opening:check --seed` first loads the cosmetics, quests and achievements shipped with the site, which never
overwrites an edit, and gives players the path cosmetics they missed. It never publishes goals, writes news or creates
accounts: those stay a person's choice.

## A player's data: copy and deletion

```bash
php artisan account:export <name or UUID> > player.json
php artisan account:delete <name or UUID> --dry-run   # what would go
php artisan account:delete <name or UUID>             # asks for a confirmation
```

A deleted player's team keeps its progression and passes to a member who stays. Real-money payments stay without their
buyer. The command ends with what is left to do by hand (game world, Discord). A new table that names players goes in
`App\Accounts\PlayerRecords`.

## Configuration

Configuration is environment-driven (see `.env.example`). Main variables (no values here):

| Variable | Purpose |
|---|---|
| `APP_KEY`, `APP_ENV`, `APP_DEBUG`, `APP_URL`, `LOG_LEVEL` | Laravel basics (`APP_DEBUG=false` in production) |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Database |
| `AZURE_OAUTH_CLIENT_ID`, `AZURE_OAUTH_CLIENT_SECRET`, `AZURE_OAUTH_REDIRECT_URI` | Microsoft login |
| `SVC_ACCOUNT_<KEY>_CLIENT_ID`, `_CLIENT_SECRET`, `_NAME`, `_ROLES` | Service accounts, synced by `php artisan app:sync-service-accounts` |
| `PAYMENTS_ENABLED` (default `false`), `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET` | Stripe Checkout for Arff packs and the supporter pack (spec 027). The key is a restricted key (Checkout Sessions and Refunds only); both come from Vault, never from the repo. Staging uses test-mode keys; live keys only on production after the legal checklist of spec 027 |
| `PAYMENTS_MONTHLY_CAP_CENTS`, `STRIPE_TAX_CODE`, `STRIPE_PRICE_ARFFS_SMALL`, `_MEDIUM`, `_LARGE`, `STRIPE_PRICE_SUPPORTER` | Monthly cap per account (5000 = 50 €), the product tax code for inline prices, optional Stripe Price ids (without them the Session carries an inline price, VAT included) |
| `ECONOMY_LOGIN_ARFFS`, `ECONOMY_MARKET_DAILY_CAP` | Arffs for the daily login (50) and the market bin's daily cap (300), spec 027; other amounts in `config/economy.php` |
| `ORBITAL_CONTRACT_ENABLED` (default `false`) | Weekly server contract (spec 033): API, scheduler, home page block, `/contract`. See `docs/api/contracts.md` |
| `LOGIN_RECAP_ENABLED` (default `false`) | "While you were away" at login (spec 033). See `docs/api/recap.md` |
| `REWARDS_STREAK_TIMEZONE` | Time zone in which a "day" of the login streak starts (`Europe/Paris` by default) |
| `VOTE_SMC_SERVER_ID` | serveurs-minecraft.org vote verification |
| `SITE_PRIVATE_BETA` | `true` until the public opening: `/play` asks for an invitation and the vote is closed |
| `SANCTUM_STATEFUL_DOMAINS`, `SESSION_*` | Session and Sanctum SPA auth. `SESSION_SERIALIZATION` is `json` (default since the Laravel 13 upgrade) or `php`; changing it logs every user out once |
| `APP_WEB_DEFAULT_LOCALE` | Website language when the visitor has no cookie or matching `Accept-Language` (`fr` by default) |
| `APP_API_DEFAULT_LOCALE` | API language when the request has no `?locale=`, cookie or matching `Accept-Language` (`en` by default) |

In Kubernetes, non-secret values come from a ConfigMap and secrets from Vault (see the `infra` repository).
The Helm chart values are documented in `charts/arffornia-website/values.yaml`.

## Release process

- Pushing to `main` builds and pushes `ghcr.io/arffornia/arffornia_website:latest` and
  `ghcr.io/arffornia/nginx_arffornia_website:latest` (signed with cosign).
- Tags `vX.Y.Z` (optionally prefixed `laravel-` or `nginx-`) publish versioned images.
- Tags `chart-X.Y.Z` publish the Helm chart to GHCR.
- Deployment is done by ArgoCD from the `infra` repository.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) and [AGENTS.md](AGENTS.md). Security reports: [SECURITY.md](SECURITY.md).

## License

Code: [MIT](LICENSE), © Brian Perret and Arffornia contributors.
Original art assets: [CC BY 4.0](LICENSE-ASSETS); credit "Brian Perret and Arffornia contributors".
Minecraft textures, skins, screenshots and mod logos in `public/images/` stay with their owners (listed in `LICENSE-ASSETS`).

Not an official Minecraft product. Not approved by or associated with Mojang or Microsoft.
