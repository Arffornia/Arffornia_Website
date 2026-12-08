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
| `app/Http/Middleware/CheckAnyRole.php` | Role checks |
| `app/Console/Commands/SyncServiceAccounts.php` | Syncs `SVC_ACCOUNT_*` env vars into `service_accounts` |
| `database/migrations`, `database/factories`, `database/seeders` | Schema, factories, demo seed |
| `resources/views`, `resources/js`, `resources/css`, `public/js` | Blade views and frontend (Vite 8) |
| `packages/progression-graph` | Progression graph viewer in TypeScript, shared with the game and the launcher (spec 018); see its README |
| `config/` | Laravel config (`app.php` has Azure OAuth, `voting.php` vote sites) |
| `tests/Feature`, `tests/Unit` | PHPUnit 13 |
| `prod.Dockerfile`, `nginx.Dockerfile`, `.docker/` | php-fpm and nginx images |
| `charts/arffornia-website` | Helm chart (php-fpm + nginx in one pod) |
| `.github/workflows` | CI, image build (`latest` for prod), preview images (`main`, `pr-<n>-<sha7>` for staging and playtest slots), Helm publish, Trivy |

## Commands

```bash
make check     # composer validate + npm run build + phpunit (what CI runs)
make test      # vendor/bin/phpunit (sqlite :memory:)
make build     # npm run build
make lint      # composer validate + i18n lint (scripts/lint-i18n.php)
make fmt       # pint (pint-test: CI checks the files a PR changes)
make phpstan   # larastan level 5 (gating in CI, errors baselined in phpstan-baseline.neon)
php artisan serve
php artisan route:list --path=api
```

## Conventions

- English for code, comments, docs, commits, issues and PRs.
- Player-facing text goes through Laravel i18n; never hardcode it (see "i18n" below).
- Conventional Commits (`fix(shop): ...`). Branches `fix/<slug>`, `security/<slug>`, `test/<slug>`, `ci/<slug>`, `docs/<slug>`.
- One PR per issue, `Closes #n`. PR body: What / Why / How it was tested / Risk & revert.
- Keep the layering: controllers stay thin, logic in services, queries in repositories.
- Behaviour changes need an issue. Design choices are for the maintainer (label `needs-decision`).

## i18n (English and French)

- Convention: **PHP array files** `lang/{en,fr}/<group>.php`, one group per page or area (`nav`, `home`,
  `rules`, `shop`, `vote`, `stages`, `messages`...), used as `__('group.key')`. No JSON lang files.
  Framework files (`validation`, `auth`, `pagination`, `passwords`) are published from Laravel; the
  French ones are adapted from Laravel-Lang (MIT).
- Every key exists in both locales with the same `:placeholders` (`tests/Unit/TranslationParityTest.php`).
- Locale: `App\Http\Middleware\SetLocale` on the `web` group: `locale` cookie (set by the EN/FR
  switcher, `POST /locale`), then `Accept-Language`, then `APP_WEB_DEFAULT_LOCALE` (`fr`). No URL prefix.
  API routes use `App\Http\Middleware\SetApiLocale`: `?locale=`, `locale` cookie, `Accept-Language`, then
  `APP_API_DEFAULT_LOCALE` (`en`); the chosen locale is sent back in `Content-Language`. API JSON messages
  live in `lang/{en,fr}/api.php`; keep the English lines stable (the mod and proxy send no locale).
- JS: Blade renders the strings as JSON (`window.AppData.i18n = @json(__('shop.js'))`,
  `window.ArfforniaI18n.widgets` in the layout); `resources/js/i18n.js` has a `t()` helper.
- Database content (#100): each player-facing text column has a `<column>_fr` twin (`news`, `shop_items`,
  `stages`, `milestones`, `progression_graphs`); the plain column is English. Models use
  `App\Models\Concerns\HasFrenchText`: `localized('name')` or `inLocale()` (a copy for views and API responses),
  fallback requested locale > English > French (`App\Support\LocalizedText`). API responses keep their shape:
  the plain field holds the resolved text. Item display names and graph categories are not translated in the
  database (ADR 0009). Admin content forms are `/admin/news` and `/admin/shop`, EN and FR side by side.
- `make lint` runs `scripts/lint-i18n.php`, which flags bare text in Blade and literal `'message'`/`'error'`
  values or `abort()` texts in controllers, middleware and services. Justified exceptions go in
  `.i18n-lint-ignore`.

## Hard rules

- Never commit secrets or `.env` files. Config values come from env vars (ConfigMap + Vault in prod).
- Never replace the owner's libraries (Nexus_*, launcher modules) with third-party ones.
- Agents may merge their own PRs (squash) after CI is green and an agent review found no blocking issue. Agents never tag, release, push to main directly, or change production.
- Never put exploit details for unfixed weaknesses in public issues or PRs.
- Do not change the JSON shape of API responses used by the mod, proxy or launcher without a ticket.

## Testing strategy

- Feature tests with `RefreshDatabase` on sqlite `:memory:` (configured in `phpunit.xml`).
- API contract tests: status code, JSON shape and role matrix for each route the mod, proxy and launcher use.
- Use factories (`database/factories`); add missing ones rather than inserting rows by hand.
- Mock external HTTP with `Http::fake()` and bind fakes for `MinecraftOauth`.
- Postgres-only behaviour (row locks, `setval`) should also run against Postgres in CI (planned).
- E2E (Playwright) is planned; see the issue tracker.

## Gotchas

- The lock is resolved for PHP 8.5 (`config.platform.php`). Bump it together with the runtime image
  (`prod.Dockerfile`) and the CI `php-version` (`ci.yml`, `e2e.yml`).
- Cache and session cookie prefixes keep the Laravel 12 formula in `config/` on purpose: the Laravel 13
  skeleton default would log everyone out and orphan cache keys. Do not "sync" them with the skeleton.
- OPcache is built into PHP 8.5; do not add it to `docker-php-ext-install`.
- Production images are built with `composer install --no-dev`: faker, ignition, phpunit are absent, so
  seeders that use factories do not run in prod.
- Rewards reach the mod through `/api/rewards/*` as typed `contents` (`App\Rewards\RewardCatalog`); never store or run console commands. Mod versions before the rewards API still read `pending_rewards.commands` over JDBC.
- Progression (spec 017, `app/Progression`): the editable tables (`stages`, `progression_graphs`, `milestones`...) are the working draft; `POST /api/progression/drafts/current/publish` freezes it as a numbered snapshot (`model_snapshots`). Player state lives in `progression_milestones`/`progression_deliveries`/`progression_events`, by milestone **key**, never row id. `completed_milestones` and `max_stage_id` are still written for clients on the old routes. The old `/stages` page and its table editor are gone: the viewer (`/progression`) and the spec 019 editor are the only implementation, and `PROGRESSION_SOURCE=fixture` (E2E only) swaps the viewer's data for `public/progression-fixture`. Until the mod and launcher leave the old routes, the draft tables are what they read: a draft edit is live for them before any publish. A frozen document keeps the `status` it was published with; the row's status (header `X-Model-Status`) says whether it is still current. Every route that serves a progression checks `ProgressionVisibility`. `resources/schemas/progression-model.schema.json` is a copy of the one in Arffornia/docs: refresh it, never edit it here.
- The in-game viewer (spec 018 D2 a) is `/embed/progression`: the same component without site chrome, off with the viewer flag. The game server mints a read-only player token (`POST /api/progression/embed-tokens`, `App\Progression\EmbedTokens`, HMAC, 15 min); the mod hands it to the page through its CEF bridge, never in a URL, and the page reads `GET /api/embed/progression/state` with it. Targeting goes through the game server (`set-target` with `milestone_key`, rule 3 checked on both sides).
- The admin editor (`/admin/progression`, spec 019, `app/Progression/Editor`) edits its own draft document (`progression_drafts`), not the tables: nothing it does is live before a publish. Every action carries the draft `revision`; a stale one gets 409. Undo and redo replay the entity changes stored per action (`progression_draft_entries`, also the audit log). Publishing an editor draft writes it into the tables and freezes the snapshot in one transaction; errors refuse it, warnings need `confirm_warnings`.
- Tutorial funnel (spec 023 Telemetry, D7): the game server's outbox posts `tutorial_*` events to `POST /api/tutorial/events` (`progression_editor`, idempotent on the mod's `id`, answers the accepted ids). They sit in `tutorial_events` with the player UUID and nothing about chat or positions, are shown at `/admin/tutorials` (`App\Tutorials\TutorialFunnel`) and are deleted by `tutorials:prune-events` (daily) after `tutorial.telemetry_retention_days` (365). The privacy page lists them: keep both in step. The viewer highlight of a tutorial step: the embed page asks the game `{type:'highlight'}` (answer `{milestone: key|null}`) on open and listens to the `arffornia:highlight` window event (`detail.milestone`); that card gets `is-mark-tutorial` (pulse) and the others dim.
- Playwright logs in through `/_e2e/login/{name}`, registered only when `APP_ENV=testing` and `E2E_LOGIN=true` (`e2e/serve.sh`). The seeded admin is `E2E_Admin`.
- Staging is seeded with `E2ESeeder` when its database is empty; `StagingDemoSeeder` then gives those players demo
  names and real skin UUIDs (`php artisan db:seed --class='Database\Seeders\StagingDemoSeeder' --force`, idempotent,
  refused in production). The E2E suite keeps the `E2E_*` names: never rename them in `E2ESeeder`.
- `arffornia/minecraft-oauth` is required as `dev-main` (fork of an abandoned package).
- Mojang's `/user/profiles/{uuid}/names` endpoint no longer exists; the `checkNewPlayer` route that used it was removed (no consumer). Players are created at Microsoft login.
- `public/css/tokens.css` is a copy of `Arffornia_Assets/ui/tokens/dist/tokens.css` (spec 018): never edit it, refresh it with `make tokens`; CI (`make tokens-check`) fails when it drifts from Assets main. Use `var(--arf-*)` for brand colours and fonts.
- Item icons by registry id are not in this repo: `/icons/{size}/{ns}/{path}.png` and `/icons/manifest.json` come from
  the `item-icons` Garage bucket (contract and refresh in `scripts/icons/README.md`). `public/images/item_textures/`
  (display-name files, `sync_textures.sh`) is the old export still read through milestone `image_path`; drop it once
  nothing reads `image_path`.
- Item display names (`WikiRepository::itemName`, used by the guide and the profile): the guide's `resources/wiki/lang`
  (Arffornia items), then `resources/item-names/{en,fr}.json`, generated from the pack's Minecraft and mod lang files
  by `scripts/item-names.sh`; French falls back to English, then to the id.
- Launcher images are stored on the php container's local disk (not shared with nginx, not persistent).
- News images (`news.imgUrl`) are paths under `public/images/news/`, shipped in both images, so they survive restarts.
  The showcase posts live in `resources/news/` (`showcase.php` plus `<slug>/{en,fr}.html`); `php artisan news:seed-showcase`
  upserts them by `slug`, so fix the text there and rerun it rather than editing those posts in `/admin/news`.
- Metrics (`app/Metrics`): `/_internal/metrics` is served only by the second nginx listener (`METRICS_PORT`, Service port `metrics`), never by the gateway-routed `http` port: the route 404s without the FastCGI parameter `METRICS_LISTENER`. HTTP counters and latency buckets are upserted into `metric_counters` after the response (`RecordHttpMetrics`), by route group (`HttpMetrics::groupFor`); reward, vote and progression figures are counted from their tables at scrape time. Add a route prefix to `groupFor` when a new area needs its own series.
- Site design (direction 6): `public/css/ui.css` holds the palette (`--ui-*`, dark and light), base, navbar,
  footer and the shared pieces; `resources/views/components/ui/*` are their Blade components (`x-ui.button`,
  `x-ui.hex`, `x-ui.chip`, `x-ui.tag`, `x-ui.panel`, `x-ui.stat-tile`, `x-ui.eyebrow`, `x-ui.progress`,
  `x-ui.section-head`, `x-ui.px-icon` from `App\View\PixelIcons`, `x-ui.mc-player`). Shapes are hexagonal or chamfered, never
  pill-round; text pages use `x-ui.panel class="ui-prose"`. Reuse these rather than adding page CSS.
  Dense pages also have `.ui-table` (in `.ui-table-wrap`), `.ui-field` with `.ui-input` and `.ui-field__error`,
  and `.ui-empty`. Admin pages extend `admin/layout` (site header plus the admin section bar) and
  open with `x-admin.head`; their layout CSS is `public/css/pages/admin.css`.
  `x-ui.progress` always shows what it measures (`label`) and the reading (`value`, default "current / max"); no
  endless animation. `resources/js/ui.ts` runs on every page (bar fill-in, `mc-skin.ts`).
- Notifications: one system, `x-ui.toasts` (in both layouts) plus `resources/js/toasts.ts`. Server side, call
  `App\Support\Toast::success|info|warning|error|reward()` before the redirect (never `->with('status')`); scripts call
  `toast()` from `toasts.ts`, or `window.arfToast({ type, title, message, icon })` / a `arf:toast` CustomEvent from
  `public/js`. Never `alert()`. Validation errors without an error toast get a generic one. Errors stay until closed;
  `icon` is a `PixelIcons` name or an image URL. `e2e/tests/toasts.spec.ts` guards stacking, timing and motion.
- Players are drawn with `x-ui.mc-player` (head or body, CSS 3D from the skin texture, crisp at any size), never
  with name-based image renderers: `App\Support\Skin::textureUrl()` points at minotar.net by UUID (mc-heads.net served
  stale or default skins). `resources/js/mc-skin.ts` adapts 64x32 and slim skins after load.
- Navbar: Progression, Guide, Shop and Vote at the top, News, Mods, Rules and Map in the "Server" menu (`children`
  in `x-ui.navbar`): a disclosure button (hover, click, Esc), folded in place in the phone menu.
- Error pages (`resources/views/errors`): 4xx pages extend `errors/layout` (full site chrome); 5xx use
  `errors/minimal` (static CSS and translations only: no auth, no `@vite`, no database). An unmatched URL never runs
  the `web` group, so `bootstrap/app.php` picks the locale with `SetLocale::resolve` when SetLocale has not run, and
  the EN/FR switch falls back to a `?locale=` GET form when there is no session.
- `/mods` and the home featured mods read `resources/mods.json`, a snapshot of Arffornia_Provisioning
  `config/launcher/modList.json` (the pack, for the count and the untagged list) and Arffornia/docs
  `docs/specs/017-progression-model/mod-tags.json` (tags). Refresh it with
  `php artisan mods:refresh <modList.json> <mod-tags.json>`; it keeps the hand-written name, logo
  (`public/images/mods/`) and EN/FR description of each mod and warns about tagged mods without one.
- Home hero loops come from Arffornia_Assets `tools/scenes/website-hero/build.sh`: `public/images/hero/<key>/`
  holds `<layout>-<width>.webm` (AV1), `.mp4` (H.264) and `.webp` (still) for `wide` (2.4:1, desktop, 1920/2560/3840)
  and `tall` (13:10, phones, 832/1248); keys in `config('site.hero_scenes')`, widths in `site.hero_widths`.
  The page shows the still (`<picture>`); `resources/js/home.ts` picks layout, width and codec and plays the loop
  over it, never with reduced motion. The loops are framed for the hero CSS crops (`public/css/pages/home.css`);
  the Assets validator (`CROPS`) checks them, so change both together. Season, Discord and launcher links are
  in `config/site.php`. The online count pings `MINECRAFT_STATUS_ADDRESS` (Server List Ping, cached 60 s);
  unset, the tile says the status is unavailable.
- Home motion: the load entrance is CSS (`public/css/pages/home-motion.css`, gated by the `motion-ok` class the home
  head sets unless motion is reduced); the scroll reveals are `resources/js/home-motion.ts`, which finds the sections
  by their existing classes (role table `ROLES`, tagged `data-motion` at runtime). Nothing is hidden at rest or
  without JavaScript, a fast scroll or a jump finishes everything, and a reveal replays once its element has gone
  back below the screen (past the 15 % arming margin) and comes up again.
  A new home section needs a `ROLES` entry to animate; `e2e/tests/home-motion.spec.ts` guards the rules.
- Home boards (milestones, score, best streak, deliveries, current streaks) and the vote ranking leave out
  players with `users.show_in_rankings` false ("appear in rankings" on their profile, `PUT /profile/rankings`).
  Every milestone count and rank (stats page, team page, home board, admin stats, home tree counts) reads
  `ProgressionStateService::countedCompletions()`: completions whose key is in the published snapshot. Rows keyed to
  an older tree stay in `progression_milestones` but do not count; the legacy `completed_milestones` list is never
  counted. Exception: the Prometheus counter `arffornia_progression_milestones_completed_total` counts every row, since
  a counter must never drop after a publish. The stats rank is per progression (ties share a rank); the home board
  is per player (`completed_by`). A board with fewer than three players shows the empty spots as "free spot" columns.
- Profile (`App\Services\ProfileService`): "last seen" and "online" come from `users.last_connexion`, which the
  playtime report of the game server (every 5 minutes while on) updates; online means seen in the last 7 minutes.
  `users.show_online` false ("show when I'm online", `PUT /profile/online`) hides both from everyone but the
  player and admins. Heatmap, next milestones and recent events follow the progression's public/private switch.
  `GET /api/profile/{name}/overview` (`ProfileService::overview`) is the same page as JSON for the launcher's profile,
  filtered for the Sanctum bearer or a guest; change both together.
- Achievements and badges (spec 024, `app/Achievements`): the catalogue is the `achievements` table (one JSON document
  per entry, `resources/schemas/achievement.schema.json`, `AchievementLint` for the rules a schema cannot say); the
  starting set is `resources/achievements/catalogue.json`, loaded with `php artisan achievements:seed-catalogue` (new
  entries are published, existing ones change only on a higher `version`). Every publish or retire takes the next
  `catalogue_revision`; the mod polls `GET /api/achievements/catalogue?since=`. Game routes (`/api/achievements/*`)
  use the `progression_editor` role the Minecraft service account already holds. `user_achievements` is the record
  (one row per player, id and level; a revoke keeps the row), a level's rewards are queued in the same transaction
  (`pending_rewards.source = achievement`) except for backfills (D8). Scores (`user_achievement_scores`) are tier points
  from `config/achievements.php`. Votes and the daily connection run `WebEvaluator`. `achievements:nightly`
  (scheduler) retires ended seasonal entries and recomputes rarity, shown only from 30 eligible players.
  `users.show_badges` hides a wall; the scoreboard and the home board also need `show_in_rankings`.
  Demo and E2E badges come from `Database\Seeders\DemoAchievements`.
- Arffs (spec 027, `app/Economy`): `users.money` is a whole-number cache of the append-only `money_ledger`. Every change
  goes through `App\Economy\Wallet` (credit, debit, capped credit) with a unique idempotency key, under a lock on the
  user's row; never write `users.money` directly. Only `refund` and `chargeback` may take a balance below zero.
  Rewards that live on the website are applied when their `pending_rewards` row is created (`PendingReward::booted`,
  `App\Rewards\RewardEffects`): a `currency` entry credits the ledger; the mod only shows it. `App\Rewards\RewardGrants`
  queues a reward once per `grant_key`. Economy routes: the game server is a service account with `reward_service`,
  the owner a `User` with the same uuid (`App\Economy\PlayerAccess`).
- Cosmetics (spec 027, `app/Cosmetics`): the catalogue is the `cosmetics` table, keyed `arffornia:<slot>/<id>` (ids match
  the Arffornia_Assets wardrobe where a model exists), loaded from `resources/cosmetics/catalogue.json` with
  `php artisan cosmetics:seed-catalogue` (an existing key changes only on a higher `asset_version`, and then the whole
  row follows the file, including price and status edited by hand). Ownership is
  `cosmetic_entitlements` (one row per player and key, a revoke keeps the row), the loadout `cosmetic_loadouts` (one key
  per player slot). Every change goes through `App\Cosmetics\Wardrobe`; a `cosmetic` reward entry grants on creation.
  Arff purchases: `POST /api/shop/cosmetics/{key}/buy` and `/undo` (24 h, never equipped, once per item). No cape slot.
- Player paths (spec 027, `app/Paths`): paths, level names, kit ids and level cosmetics are in `resources/paths/paths.json`,
  kits in `resources/kits/<id>.json` (RewardCatalog format), thresholds and the 24 h switch cooldown in `config/paths.php`.
  Quests are the `path_quests` table, loaded from `resources/paths/quests.json` by `php artisan paths:seed-quests` (also
  checks every kit; an existing quest changes only on a higher `version`); unverified ids stay `draft`. XP goes through
  `App\Paths\PathProgress` only: `path_xp_events` (unique key, a quest counts once per player) and `player_paths.xp` as
  its cache; a level's kit and cosmetics are queued once per player, path and level ever (`path_level_grants`). Quest
  XP and Arffs come from the catalogue, never from the game server; only the active path's quests count.
  `GET /api/players/{uuid}/paths` is public (no privacy switch yet); it leaves out the banked tour XP.
- Stripe payments (spec 027, `app/Payments`): off unless `PAYMENTS_ENABLED=true` and `STRIPE_SECRET` is set; never put a
  key in the repo or in staging/prod config files (Vault only). Products are `config/payments.php` (not `shop_items`
  rows, so paid packs never appear in the Arff shop or `shop/buy`). `/shop/arffs` lists them publicly; `POST
  /shop/checkout/{product}` checks the waiver box, the 50 € monthly cap (under a lock on the user) and the shop lock,
  writes a `created` payment and opens a Checkout Session. `Payments::fulfil` is the one fulfilment, run by the webhook
  and the return page, idempotent on the Session id: it queues one `pending_rewards` row (`grant_key payment:<id>`) with
  the `currency` and `cosmetic` entries. `POST /api/payments/stripe/webhook` verifies the signature with the SDK, drops
  known event ids (`stripe_events`) and runs inline (there is no queue worker). Refunds and disputes take the Arffs back
  through the ledger (`ref payment:<id>`, never twice) and revoke the supporter items; a dispute locks the shop
  (`users.shop_locked_at`); a won dispute or a `warning_closed` inquiry gives everything back, a lost one keeps the lock
  until an admin clears `shop_locked_at` by hand. An event that comes before its fulfilment answers 409 and is not
  recorded, so Stripe retries; an event about a charge the site did not create is recorded and ignored. A paid Session
  that does not match its payment row (amount, currency, metadata) delivers nothing, becomes `review` and logs a
  critical line for an admin, who settles it with the admin refund, never by delivering it by hand (it still counts in the cap). Adaptive Pricing is off so the amount is always the euro price. The monthly cap counts
  open sessions under a lock, so racing checkouts cannot pass it; a payment counts in the month its session was opened,
  so a session opened late on the last day and paid after midnight leaves the next month's cap untouched.
  Tests fake Stripe at the SDK HTTP client (`tests/Support/FakeStripeHttpClient.php`), never the network. Local runs:
  `stripe listen --forward-to <host>/api/payments/stripe/webhook`.
- phpstan is gated in CI against `phpstan-baseline.neon`: do not add errors, and shrink the baseline when you fix some. Pint is gated on the files a PR changes.

## Related repos

`Arffornia_Mods` (NeoForge mod), `Arffornia_Proxy` (Velocity), `Arffornia_Launcher_V.5.2` (Electron),
`minecraft-oauth` (Microsoft login library), `keycloak-theme-arffornia` (infra Keycloak login theme, not
player login), `infra` (Kubernetes/GitOps deployment of this site).
