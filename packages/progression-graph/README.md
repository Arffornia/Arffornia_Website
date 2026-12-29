# Progression graph viewer

The one renderer of the progression graph (spec 018 item 3, decision D2 a): the website page, the
in-game WebGUI screen and the launcher all mount this component. No framework, about 19 kB of JS
and 12 kB of CSS once built.

## Input

- **Snapshot**: the spec 017 model (`progression-model.schema.json` in Arffornia/docs) plus a
  `layout` block (`arffornia.progression-layout/1`). The layout is computed once per snapshot by
  `src/layout.ts` (ELK layered, one partition per stage, Brandes-Koepf balanced, one input port per
  incoming link) and never by the viewer.
- **Player state** (optional): `{ done, open_stage, deliveries }`, the part of
  `GET /api/progressions/{id}/state` (spec 017) the viewer reads. Without it the viewer shows the
  catalog, with no done, available or locked state.
- **Icons**: a function from an item id to the URL of its 3D inventory render.

```ts
import { mountProgressionGraph } from './src/index.ts';

const handle = mountProgressionGraph(element, { snapshot, state, locale: 'fr', icon: (item) => urls[item] ?? null });
handle.focus('mekanism/mekanism_advanced_tank');
```

## What it draws

- One row per graph, stages as shared columns, the open stage highlighted. Rows start with the tutorial,
  then follow the stage a graph opens at, then its tag group (the most used tag, magic graphs together),
  then the name. A row is as tall as its milestones. Its name is part of the drawing
  (`src/names.ts`): left of the row's first milestone, centred on the row, in the map's own units, so it pans, zooms
  and leaves the view with the milestones. No link passes there: links only run right of a row's first milestone.
- Stage names stay pinned to the top of the view while scrolling. The view opens on the names, the first goals of
  the open stage (or the first stage a shown row reaches) and its first row, at a readable zoom (`openingZoom`). When the map is
  too narrow for the names and the open stage together, it opens on the open stage. Fit includes the names.
- A milestone's tile is its first unlocked item that has a render, else the item it asks for, else the
  title's initials.
- Done, available and locked milestones; done is a check mark and a quiet neutral, available a thick orange ring,
  locked a faded dashed tile: told apart by shape as well as colour. Orange is the only accent, red means an error.
- Hovering a milestone highlights its whole lineage: everything it needs (upstream, ink) and
  everything it opens (downstream, orange); the rest dims. A click pins it and opens the detail panel.
- Requirements pointing to a later stage are data errors: a red `!` badge on the milestone, with
  the reason in its tooltip and in the panel; the link is drawn (orthogonal, dashed red) only while
  the milestone is hovered or selected.
- Header, one line on a desktop: progress of the open stage against its threshold (the tick), what is left to do,
  and the module deliveries that open the next stage. The full sentences are in the tooltips.
  The last stage keeps its deliveries. On a phone three deliveries share one row, with counts cut to `18k/25k`.
- Filters, one line: "Mods" opens the list of graphs (the first pick shows only that one, the next ones add, none
  left shows all) and tag chips (`graphs[].tags`: tech, magic, farming...) show the graphs with that tag, again to
  show all. A filled orange chip is on; with no filter only "All" is. Pan, wheel zoom, fit, sun/moon theme switch
  bottom right, Escape to close.
  While a filter is on, a bar above the map names it and removes it, and so does Escape once the panel is closed
  (`escapeHint: false` hides the key where the host keeps Escape). `onFilterChange` reports the viewer's own changes.
  `getFilter()` and `setFilter()` carry the choice over a new mount.
- `target` (the milestone the player targets): orange ring, and a map tool (key T) that flies to it and
  opens it. No tool without a target, or when the snapshot no longer has that milestone.
- Off-screen beacon: when the targeted milestone or a `tutorial` mark is out of view, a button pinned to the map
  edge (under the stage band, above the map tools, left of the panel and the notice) points at it with its name;
  a click or Enter flies there and focuses it, and the beacon hides once the milestone is in view. The edge math
  is `src/beacon.ts`.
- Ctrl+K (Cmd+K): command palette over milestones, items, mods and stages; Enter flies to the result
  (no animation with `prefers-reduced-motion`).
- Arrow keys walk the graph from the selection: left to a requirement, right to a dependent, up and
  down in the stage column. The selection is kept in the URL (`#m=<key>`) so a view can be shared.
- With a player state, the panel lists the path still to do before the selected milestone.

## Editing hooks

The admin editor (spec 019) mounts the same component with `panel: false` (it shows its own panel),
`onSelect`, `onPick` (every click, with the milestone, link, graph row and stage column under the
pointer; return true to skip the selection), `draggable` and `onDrop` (drag a milestone in move mode),
and `marks` (an `is-mark-<kind>` class per milestone, for diff highlights; `target` rings the targeted
milestone). `panelAction` adds a host element under the panel head: the in-game page puts its target button there. `getView`/`setView` keep the
pan and zoom when the editor mounts the graph again after a change, `showGraphs` filters the rows.

## Theme

The host decides: `theme` at mount, `handle.setTheme()` afterwards, and `onThemeChange` when the
viewer's own switch is used. On the website the graph follows the site theme and its switch drives it.

## Commands

```bash
npm run typecheck                 # tsc on the package
npm test                          # node --test: state rules and layout invariants on the current tree
npm run build:progression-graph   # dist/progression-graph.js (IIFE, global ArfforniaProgressionGraph) + .css
node packages/progression-graph/scripts/build-fixture.ts <model-v1.json> <backup.json> <item_textures dir> public/progression-fixture
node packages/progression-graph/scripts/fetch-fixture-icons.ts https://staging.arffornia.com public/progression-fixture
```

`fetch-fixture-icons.ts` copies the 36 px icon of every item the fixture tree names from a host that serves the
item-icons bucket (`scripts/icons/README.md`) into `public/progression-fixture/icons/`, and writes `icons.json` in
the bucket manifest format, so the fixture viewer and the e2e tests load real icons without the network. Run it
after `build-fixture.ts`.

The fixture in `public/progression-fixture` is the 31 Jul 2026 tree converted by
`scripts/progression.py convert` in Arffornia/docs, with demo stage modules and a demo player
state. The website serves it at `/progression` when `PROGRESSION_VIEWER=fixture`, until the spec 017
snapshot and state endpoints exist.
