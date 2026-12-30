---
paths:
  - "app/Rewards/**"
  - "app/Achievements/**"
  - "app/Economy/**"
  - "app/Cosmetics/**"
  - "app/Paths/**"
  - "app/Content/**"
  - "app/Payments/**"
  - "app/Contracts/**"
  - "config/contracts.php"
  - "resources/contracts/**"
  - "app/Models/**"
  - "config/achievements.php"
  - "config/paths.php"
  - "config/payments.php"
  - "resources/achievements/**"
  - "resources/cosmetics/**"
  - "resources/paths/**"
  - "resources/kits/**"
  - "resources/shop/**"
  - "resources/content/**"
  - "resources/content-facts/**"
  - "resources/schemas/**"
  - "routes/**"
  - "database/migrations/**"
  - "tests/**"
---

# Rewards, achievements, Arffs, cosmetics, player paths and Stripe payments (specs 024, 027)

- Rewards reach the mod through `/api/rewards/*` as typed `contents` (`App\Rewards\RewardCatalog`); never store or run console commands. Mod versions before the rewards API still read `pending_rewards.commands` over JDBC.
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
- The currency's name for players is `lang/{en,fr}/currency.php` and nowhere else (`CurrencyNameTest`): provisional "coins"
  since 2026-12-29, one line to change. Internal names (`arffs` fields, routes, classes) stay.
- Shop page (`App\Cosmetics\Showcase`): every published cosmetic with a price, by family, "coming soon" until its key is in
  `shop.cosmetics_shown_in_game`. That list is what `Cosmetic::isForSale` and the buy route follow: never add a cosmetic
  the mod does not draw (`OutfitContractTest` has the mod's list, and the JSON it reads from `GET /players/{uuid}/cosmetics`). A picture is `public/images/cosmetics/<id>.webp`, rendered from the Arffornia_Assets model.
  `shop.money_report` holds the owner's own figures: never fill or estimate them.
- Shop items: `resources/shop/catalogue.json`, loaded with `php artisan shop:seed-catalogue` (each `slug` once, an existing
  item keeps its text and price; refuses production without `--allow-production`). It is empty: the owner refused the
  decorative items, coins buy cosmetics only (ADR 0018).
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
  Page `/wardrobe` (`App\Cosmetics\Closet`): the signed-in player's own outfit only, a plain form per card; it says
  "not visible in game yet" for each cosmetic missing from `shop.cosmetics_shown_in_game` (once for a whole slot), and that choosing a
  purchase still open to undo ends its refund.
  Arff purchases: `POST /api/shop/cosmetics/{key}/buy` and `/undo` (24 h, never equipped, once per item). No cape slot.
  On the site, `CosmeticPurchaseController`: one confirmation page each (`/shop/cosmetics/{key}`, `/wardrobe/refund/{key}`),
  same `Wardrobe` methods. Their forms send back the offer shown (`PurchaseOffer`: price and purchase number), so a repeated
  form changes nothing and an old one never buys again. The number counts the player's `cosmetic_buy` ledger rows for the
  item (`ref`), which survive `players:reset`: never take it from the entitlement. Buying never equips: wearing would end the refund.
- Player paths (spec 027, `app/Paths`): paths, level names, kit ids and level cosmetics are in `resources/paths/paths.json`,
  kits in `resources/kits/<id>.json` (RewardCatalog format), thresholds and the 24 h switch cooldown in `config/paths.php`.
  Quests are the `path_quests` table, loaded from `resources/paths/quests.json` by `php artisan paths:seed-quests` (also
  checks every kit; an existing quest changes only on a higher `version`); unverified ids stay `draft`. XP goes through
  `App\Paths\PathProgress` only: `path_xp_events` (unique key, a quest counts once per player) and `player_paths.xp` as
  its cache; a level's kit and cosmetics are queued once per player, path and level ever (`path_level_grants`). Quest
  XP and Arffs come from the catalogue, never from the game server; only the active path's quests count.
  `GET /api/players/{uuid}/paths` is public for players with `show_in_rankings`; the others get the 404 of an unknown
  player, except for the game server, the player and admins (send the token). It leaves out the banked tour XP.
  The profile card (`App\Paths\PathOverview`) follows the same rule and adds the open quests when the progression is
  visible: published, not done, in the pack (`site.pack`), stage and milestone conditions met. The mod never sends the
  count inside a quest, so the site shows none.
  The staging admin reset (`POST /api/progression/reset`, `scope` `all` or `paths`, `PathProgress::reset`) is the one
  exception to "once ever": it deletes the player's path rows, XP ledger and level grants, frees the grant keys of the
  level and tour kits (undelivered ones are dropped) so a replay delivers them again, and keeps the Arffs ledger, so a
  replayed quest pays XP but not Arffs (and answers `arffs: 0`). Kits carry no `currency` today; a kit that did would
  pay it again on a replay, because `RewardEffects` keys its credit on the new reward id.
  Kits and quests are checked by `php artisan content:check` (`app/Content`, run in `make test`) against the mod's
  quest grammar (`resources/content/trigger-registry.json`), the pack items and milestone gates
  (`resources/content-facts`, rebuilt with `content:facts` and `scripts/content/world_facts.py`) and the denylist; the kits
  of levels 1 and 2 and the early quests use `core_mods` only; `content:draft <path>` proposes drafts.
  `content:points` prints the points each path can really give per stage, in the demo and in the full pack; an
  `advancement_earned` quest needs an entry in `resources/content/advancement-proofs.json` (`PathPointsTest`).
  See `resources/content/README.md`.
- `php artisan opening:check` (`app/Opening/OpeningCheck.php`) says what a site still needs before players join and how
  to fix it; exit code 1 when something would stop them. `--seed` first runs the three catalogue seeders above and gives
  players the path cosmetics they missed. A new catalogue, table or setting a first evening needs gets a check there.
  A path level whose cosmetic is unknown still gives the path and the kit, and logs an error.
- `php artisan players:reset` (`App\Services\PlayersResetService`) brings every player back to a first join: a dry run that
  only counts, unless `--write` is given, then one transaction. What was won by playing goes; accounts, `grade`, `role`,
  payments, shop purchases and staff gifts stay, and Arffs paid in euros come back on top of the starting balance. The
  ledger keeps its rows: quest and cosmetic keys are renamed so quests pay and cosmetics sell again, and one `admin` row
  per account sets the balance. A cosmetic bought before the reset stays, but its purchase can no longer be undone.
  A new table fails `PlayersResetTest` until someone decides what a reset does with it.
- Stripe payments (spec 027, `app/Payments`): off unless `PAYMENTS_ENABLED=true` and `STRIPE_SECRET` is set; never put a
  key in the repo or in staging/prod config files (Vault only). Products are `config/payments.php` (not `shop_items`
  rows, so paid packs never appear in the Arff shop or `shop/buy`). `/shop/arffs` publicly lists those whose cosmetics the game all draws (`Payments::productsForSale`, so not the supporter pack today), and is a 404 while payments are off; `POST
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
- Orbital contract (spec 033 section 2, `app/Contracts`): off unless `ORBITAL_CONTRACT_ENABLED=true` (`feature:contracts` answers 404).
  The website owns the state: `ContractEngine::advance` (scheduler every minute, and before each delivery) applies the
  20:00 lifts and the Monday 18:00 opening in Paris wall time, late runs catch up. A contract counts player actions with
  the quest grammar (`resources/contracts/catalogue.json`, checked by `content:check`: only triggers one player cannot
  farm for everyone, core mods, items no recipe turns back, with the evidence in the file). One player counts for half
  of the goal at most; an unfinished contract gets one more week; contributors are paid on the first Monday at the latest. `DeliveryDesk` stores one final
  answer per delivery id, so a retry never counts twice. Payouts are one `pending_rewards` row (`grant_key
  contract:<id>:<user>`) plus path XP. It reads the open stage of active players to pick the next contract and never writes a progression table. The mod's contract is `docs/api/contracts.md`:
  change both together.
