---
paths:
  - "app/Progression/**"
  - "app/Tutorials/**"
  - "app/Http/Controllers/**"
  - "routes/**"
  - "resources/schemas/**"
  - "packages/progression-graph/**"
  - "resources/views/embed/**"
  - "resources/views/admin/**"
  - "database/migrations/**"
  - "app/Services/**"
  - "app/Repositories/**"
---

# Progression model, viewer, editor, tutorial funnel and counted completions (specs 017-019, 023)

- Progression (spec 017, `app/Progression`): the editable tables (`stages`, `progression_graphs`, `milestones`...) are the working draft; `POST /api/progression/drafts/current/publish` freezes it as a numbered snapshot (`model_snapshots`). Player state lives in `progression_milestones`/`progression_deliveries`/`progression_events`, by milestone **key**, never row id. `completed_milestones` and `max_stage_id` are still written for clients on the old routes. The old `/stages` page and its table editor are gone: the viewer (`/progression`) and the spec 019 editor are the only implementation, and `PROGRESSION_SOURCE=fixture` (E2E only) swaps the viewer's data for `public/progression-fixture`. Until the mod and launcher leave the old routes, the draft tables are what they read: a draft edit is live for them before any publish. A frozen document keeps the `status` it was published with; the row's status (header `X-Model-Status`) says whether it is still current. Every route that serves a progression checks `ProgressionVisibility`. `resources/schemas/progression-model.schema.json` is a copy of the one in Arffornia/docs: refresh it, never edit it here.
- The in-game viewer (spec 018 D2 a) is `/embed/progression`: the same component without site chrome, off with the viewer flag. The game server mints a read-only player token (`POST /api/progression/embed-tokens`, `App\Progression\EmbedTokens`, HMAC, 15 min); the mod hands it to the page through its CEF bridge, never in a URL, and the page reads `GET /api/embed/progression/state` with it. Targeting goes through the game server (`set-target` with `milestone_key`, rule 3 checked on both sides). The page never zooms on a Ctrl+wheel (`resources/js/progression-page-size.ts`): its size is the mod's, from the GUI scale.
- The admin editor (`/admin/progression`, spec 019, `app/Progression/Editor`) edits its own draft document (`progression_drafts`), not the tables: nothing it does is live before a publish. Every action carries the draft `revision`; a stale one gets 409. Undo and redo replay the entity changes stored per action (`progression_draft_entries`, also the audit log). Publishing an editor draft writes it into the tables and freezes the snapshot in one transaction; errors refuse it, warnings need `confirm_warnings`.
- Recipe datapack (`GET /api/progression/datapack`, `App\Services\RecipeDatapackService`): a `crafting` unlock's `recipes` (`[{id, body}]`, the mod's `arffornia:staged` lock around the original recipe) are stored in `staged_recipes` and written at the original's own id, never a `neoforge:false` ban there; `gate` and `title` always come from the owning milestone as it is now (`App\Progression\StagedRecipes`), and import refuses a body that is not staged, gated by another milestone, nested, not around a crafting recipe, on a non-`crafting` unlock or wrapped twice. The inner recipe stays decoded JSON objects end to end (`StagedRecipes::decode`, cast `StagedAwareJson`): a PHP array would write `{}` back as `[]` and the game would drop the recipe. The Crafter is retired: machine recipes with no machine or `arffornia:crafter` are not published, nor are their unlock's bans, so the original still crafts.
- Tutorial funnel (spec 023 Telemetry, D7): the game server's outbox posts `tutorial_*` events to `POST /api/tutorial/events` (`progression_editor`, idempotent on the mod's `id`, answers in `accepted` the ids the mod may drop: recorded, or invalid and also listed in `refused`). They sit in `tutorial_events` with the player UUID and nothing about chat or positions, are shown at `/admin/tutorials` (`App\Tutorials\TutorialFunnel`) and are deleted by `tutorials:prune-events` (daily) after `tutorial.telemetry_retention_days` (365). The privacy page lists them: keep both in step. The viewer highlight of a tutorial step: the embed page asks the game `{type:'highlight'}` (answer `{milestone: key|null}`) on open and listens to the `arffornia:highlight` window event (`detail.milestone`); that card gets `is-mark-tutorial` (pulse) and the others dim. In a tutorial plot the page shows the plot's own progression, not the team's: it asks `{type:'tour'}` on every refresh (answer `{tour: {target, delivered, goals: [{key, deliver, unlocks}], names: {itemId: name}} | null}`, `names` optional and used before the site's own, `resources/js/progression-tour.ts`); an older mod refuses the request and the page behaves as before. The graph names items as the game does (`GET /api/progression/item-names?locale=`, `ProgressionItemNamesController`: the wiki lang files, then `resources/item-names`); an item neither knows is named from its id.
- Home boards (milestones, score, best streak, deliveries, current streaks) and the vote ranking leave out
  players with `users.show_in_rankings` false ("appear in rankings" on their profile, `PUT /profile/rankings`).
  Every milestone count and rank (stats page, team page, home board, admin stats, home tree counts) reads
  `ProgressionStateService::countedCompletions()`: completions whose key is in the published snapshot. Rows keyed to
  an older tree stay in `progression_milestones` but do not count; the legacy `completed_milestones` list is never
  counted. Exception: the Prometheus counter `arffornia_progression_milestones_completed_total` counts every row, since
  a counter must never drop after a publish. The stats rank is per progression (ties share a rank); the home board
  is per player (`completed_by`). A board with fewer than three players shows the empty spots as "free spot" columns.
- Team changes (`TeamService`, `ProgressionUnion`): a new team takes its founder's own progression (the game ties
  machines to its id) and the founder keeps a copy. The founder gets it back when the team empties if they left last by
  `observed_at`, never by arrival order, or if nobody else advanced it since. Both sides are then united, and the
  progression no longer used stays with `merged_into_id` set: its id answers for the one that replaced it
  (`Progression::inUse`), rankings and statistics skip it (`Progression::unusedIds`). Never delete a progression.
  What a team gives back replaces its founder's own progression only, never the ones of teams they founded since,
  except the team they are in when it started from what they had on leaving. Copies are not followed.
  A copy inherits deliveries as `module_carried` events, which is how a union counts each delivery once.
