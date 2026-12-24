# Path kits and quests pipeline (spec 027)

Facts come from the pack, a tool proposes drafts, `content:check` proves every entry. People only name and pick.
Nothing is checked at server boot (decision 2026-12-08).

| File | What |
|---|---|
| `resources/paths/paths.json` | Paths, levels, kit ids, cosmetics; `mods` per path and `shared_mods` (P9 path scope) |
| `resources/paths/quests.json` | The quest catalogue (`paths:seed-quests` loads it) |
| `resources/kits/*.json` | Kits, RewardCatalog format |
| `resources/contracts/catalogue.json` | Weekly contracts (spec 033), in the order the weeks take them. Same grammar as the quests, `target` events for one share |
| `resources/schemas/{paths,path-quests,kit,contracts}.schema.json` | Shapes |
| `resources/content/trigger-registry.json` | The quest grammar the mod evaluates: triggers and their event fields, conditions and their required arguments. Copied from Arffornia_Mods (commit in the file); refresh it when the mod changes |
| `resources/content/denylist.json` | Pace-changers no kit may hold (P3), as globs |
| `resources/content/world-sources.json` | Items a player gets in a way the recipe checker of the docs does not know, each with its evidence |
| `resources/content/advancement-proofs.json` | Why a player can earn each advancement a quest names: the items it takes, and what the world or the mod gives. A quest on an advancement without a proof counts for no points |
| `resources/content-facts/{items,progression,meta}.json` | Pack items (block and crafting-table flags) and tags, milestone unlocks and deliveries, input hashes. Written by `content:facts`, committed |
| `resources/content-facts/{reach,world}.json` | The first stage each item can be had at (whole pack, and core mods only); advancements, dropped items, counted biomes. Written by `scripts/content/world_facts.py`, committed |

## Refresh the facts

Needs a recipe dump (`/arffornia dump recipes` on a server with the pack) and a progression model document
(`GET /api/progression/model`, or a generator proposal from Arffornia/docs `progression_gen.py`).

```bash
php artisan content:facts --dump=<dump dir> --model=<model.json> [--lock=<modList.lock.json>]
python3 -I scripts/content/world_facts.py --docs <Arffornia/docs checkout> --dump <dump dir> \
    --core-dump <demo pack dump> --model <model.json> --mods <pack mods folder> --minecraft <1.21.1 client jar>
php artisan content:check
```

The committed facts come from the 2026-12-16 dump, the published staging model (version 6), and for the core mods the
2026-12-22 dump of the demo pack, which holds those mods and their libraries. The checker is `recipe_graph.py` of
docs@bbbc55b: an item no recipe makes counts as found only with a proof, in the docs' `world-sources.json` or in ours.
Use the same model for both commands: `content:check` refuses facts from two models.

`tests/fixtures/content/demo-slice.json` is the same for the progression of the private demo, which is another model:
`scripts/content/demo_slice_facts.py` writes it and `DemoSliceContentTest` reads it. A path kit holds only items of
both packs.

## Write content

1. `php artisan content:draft <path>` writes `resources/paths/drafts/<path>.json`, a work file: do not commit it. Each draft is correct by construction:
   ids from the pack, a gated target carries the `team_has` of its milestone, `status: draft`.
2. Pick drafts, move them to `quests.json`, write a name (80 characters) and a sentence (200) in English and French, keep or adjust XP within
   the band (`config/paths.php` `band_xp`). Kit candidates go into `resources/kits/<path>_<level>.json`.
3. Publish by setting `status: published`. A changed published quest needs a higher `version`, or the seeder keeps the old one.
4. `php artisan content:check` (also run by `make test`). Errors block; warnings are for people to judge.

## What content:check proves

| Rule | Severity |
|---|---|
| Schemas of paths, quests, kits; en and fr names within 80 characters and descriptions within 200 | error |
| Levels match `config/paths.php`; every level kit has a file; level cosmetics exist in the cosmetics catalogue | error |
| Kits: RewardCatalog valid and 36 slots; ids in the pack; never gated by a milestone; never denylisted; never the Space Elevator; only the path's mods | error |
| Path kits: items only (no Arffs, keys or permissions, so a reset or a second account gains little); nothing that needs a milestone, directly or through an ingredient, except `kit_waivers`; at most 1 % of a milestone's delivery | error |
| Kits of levels 1 and 2: core mods only, and makeable from the start both with those alone and in the whole pack, except `kit_waivers` | error |
| Early quests: core mods only, and makeable at stage 1 with those alone | error (published), warning (draft) |
| The tour and the early quests open from the start give enough XP for level 2 | error |
| Quests: trigger emitted by the mod; arguments are fields of that trigger and scalars (the matcher skips lists); `min_` only on numbers; conditions known with their arguments; ids, milestones, advancements and machines exist | error (published), warning (draft) |
| Quests: `item_crafted` needs a crafting-table recipe, `item_obtained` something that drops the item: the mod sees nothing else | error (published), warning (draft) |
| Quests: a gated target needs `team_has` of its milestone or `stage_at_least` its stage; an ungated one that needs a later stage, `stage_at_least` that stage | error (published), warning (draft) |
| Quests: a counter on placed, broken or used blocks needs `distinct_positions`; block arguments name blocks; no `false` argument, which the mod ignores; `stat_reached` names its `stat` | error (published), warning (draft) |
| Quests: `item_obtained` never counts above 1: a dropper, a broken container or a merged stack hides where an item comes from. Count the craft that uses it up, after looking in the dump for a recipe that gives it back | error (published), warning (draft) |
| Quests: a target above 1 needs `count` or a value trigger; no more biomes than the game counts; XP within the band; Arffs within bounds; unique keys under the path | error (published), warning (draft) |
| Contracts: `item_crafted` or `entity_killed` only, on a named item or entity; every rule of the quest grammar; core mods only; the reward block is no part of a progression; one contract at least is open at stage 1 | error |
| Facts missing `reach.json` or `world.json`, or built from two models | error |
| Quests: an item of both packs that each locks behind a different goal needs `waits_for`, which names the goal of each pack (`demo-launcher`, `launcher`), null for none. The site sends the one of `SITE_PACK` as a `team_has` condition | error |
| Nothing impossible is shown in either pack: a published quest, an achievement or one of its levels, a cosmetic or a guide page a player of a pack can never do or get is listed for that pack in `pack-visibility.json`, and leaves the list once it is possible. Contracts and crates fit every pack | error |
| A condition stricter than the gate, or a stage condition on an ungated target | warning |
| Published XP plus the tour XP short of the last level | warning |
| A denylist pattern that matches no item | warning |

## What a pack hides

`pack-visibility.json` lists, for each value of `SITE_PACK`, what its players can never do or get, with the reason. The site
reads it in one class (`App\Content\PackVisibility`): its pages, the launcher and the mod get the content without these
entries. Nothing is deleted and what a player already won stays visible. Content of a mod the pack does not have, vote
achievements while `SITE_PRIVATE_BETA` is on and supporter cosmetics while `PAYMENTS_ENABLED` is off are hidden without a line.

When `content:check` says `pack_impossible`, make the entry possible or add its line. When it says `pack_visibility`, remove the line.
The posts of `resources/news/showcase.php` are listed by hand: a program cannot tell which pack a text describes.

## Points per path

`php artisan content:points` prints the points each path can really give, stage by stage, in the demo pack and in the
full pack: published quests whose target the pack holds and whose conditions its progression can meet, plus the tour.
`PathPointsTest` keeps three promises: in the demo, every path reaches level 5 by stage 2 (the last one played over the
five beta evenings) even without its biggest quest; none does with stage 1 alone; every path also gets there in the full pack.
A new quest on an advancement needs its entry in `advancement-proofs.json`.

Not covered yet: whether a recipe turns a contract's item back into its ingredients (a craft loop: say in `evidence`
that you looked in the dump; andesite alloy fails), the stage crates and the first-join kit (Mods CI), version bumps against `origin/main`, the time a
quest takes, and biomes a datapack adds to Adventuring Time (the check uses the smallest list of the pack).
