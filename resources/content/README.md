# Path kits and quests pipeline (spec 027)

Facts come from the pack, a tool proposes drafts, `content:check` proves every entry. People only name and pick.
Nothing is checked at server boot (decision 2026-12-08).

| File | What |
|---|---|
| `resources/paths/paths.json` | Paths, levels, kit ids, cosmetics; `mods` per path and `shared_mods` (P9 path scope) |
| `resources/paths/quests.json` | The quest catalogue (`paths:seed-quests` loads it) |
| `resources/kits/*.json` | Kits, RewardCatalog format |
| `resources/schemas/{paths,path-quests,kit}.schema.json` | Shapes |
| `resources/content/trigger-registry.json` | The quest grammar the mod evaluates: triggers and their event fields, conditions and their required arguments. Copied from Arffornia_Mods (commit in the file); refresh it when the mod changes |
| `resources/content/denylist.json` | Pace-changers no kit may hold (P3), as globs |
| `resources/content-facts/` | Pack items (block and crafting-table flags) and tags, milestone unlocks and deliveries, with input hashes in `meta.json`. Written by `content:facts`, committed |
| `resources/paths/drafts/<path>.json` | Generator output: draft quests, kit candidates, an XP and mod coverage report. Never loaded |

## Refresh the facts

Needs a recipe dump (`/arffornia dump recipes` on a server with the pack) and a progression model document
(`GET /api/progression/model`, or a generator proposal from Arffornia/docs `progression_gen.py`).

```bash
php artisan content:facts --dump=<dump dir> --model=<model.json> [--lock=<modList.lock.json>]
php artisan content:check
```

The committed facts were built from the 2026-12-16 dump and the proposal `proposal-docs168.json` (a draft model, see
`meta.json`). Rebuild them from the live model once the published graph uses the same milestones.

## Write content

1. `php artisan content:draft <path>` writes `resources/paths/drafts/<path>.json`. Each draft is correct by construction:
   ids from the pack, a gated target carries the `team_has` of its milestone, `status: draft`.
2. Pick drafts, move them to `quests.json`, rename them in English and French (80 characters), keep or adjust XP within
   the band (`config/paths.php` `band_xp`). Kit candidates go into `resources/kits/<path>_<level>.json`.
3. Publish by setting `status: published`. A changed published quest needs a higher `version`, or the seeder keeps the old one.
4. `php artisan content:check` (also run by `make test`). Errors block; warnings are for people to judge.

## What content:check proves

| Rule | Severity |
|---|---|
| Schemas of paths, quests, kits; en and fr texts within 80 characters | error |
| Levels match `config/paths.php`; every level kit has a file; level cosmetics exist in the cosmetics catalogue | error |
| Kits: RewardCatalog valid and 36 slots; ids in the pack; never gated by a milestone; never denylisted; never the Space Elevator; only the path's mods | error |
| Quests: trigger emitted by the mod; arguments are fields of that trigger and scalars (the matcher skips lists); `min_` only on numbers; conditions known with their arguments; ids and milestones exist | error (published), warning (draft) |
| Quests: a gated target needs `team_has` of its milestone or `stage_at_least` its stage | error (published), warning (draft) |
| Quests: a target above 1 needs `count` or a value trigger; XP within the band; Arffs within bounds; unique keys under the path | error (published), warning (draft) |
| A trigger a spec plans but the mod does not emit yet | warning |
| A condition stricter than the gate, or a stage condition on an ungated target | warning |
| Published XP plus the tour XP short of the last level | warning |
| A denylist pattern that matches no item | warning |

Not covered yet: gates through ingredients (an item whose recipe needs a gated item; needs the recipe graph of
Arffornia/docs), the stage crates and the first-join kit (Mods CI), version bumps against `origin/main`.
