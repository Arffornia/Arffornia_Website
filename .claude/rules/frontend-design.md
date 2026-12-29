---
paths:
  - "resources/views/**"
  - "resources/js/**"
  - "resources/css/**"
  - "public/css/**"
  - "public/js/**"
  - "app/View/**"
  - "app/Support/**"
  - "bootstrap/app.php"
  - "config/site.php"
  - "public/images/hero/**"
  - "e2e/tests/**"
---

# Site design system, notifications, players, navbar, error pages and home

- `public/css/tokens.css` is a copy of `Arffornia_Assets/ui/tokens/dist/tokens.css` (spec 018): never edit it, refresh it with `make tokens`; CI (`make tokens-check`) fails when it drifts from Assets main. Use `var(--arf-*)` for brand colours and fonts.
- Theme colours: `public/css/theme.css` is the only file where a colour depends on the theme; every name has a dark and
  a light value (`tests/Unit/ThemeTokensTest.php`). The light theme is its own design, not the dark one inverted: three
  sheets of warm paper (page, card, inset), ink, brown shadows, `--ui-accent` for small orange text and
  `--ui-accent-big` for 24px and more. Cards take their corners and shadow from `--ui-panel-clip`, `--ui-bevel` and
  `--ui-panel-shadow` (a clip would cut the shadow off). `.ui-scene` marks text over a scene and follows the theme,
  `.ui-dark` marks text over a photo and stays light on dark. `e2e/tests/contrast.spec.ts` measures every page in both
  themes: add new pages to its list. The progression graph is a package of its own, also used by the launcher and the
  game: its light colours are in `packages/progression-graph/src/style.css` and repeat the values of `theme.css`. After a change, run `tools/sync-site-theme.sh` in Arffornia_Launcher. The day loops
  of the hero end on `--ui-bg` (`PAGE` in the Assets `build.sh`, `THEMES.day` in `factory.js`): change them together.
- Owner's style rules (2026-12-29), held by `tests/Unit/SiteStyleTest.php`: no card or notification with a coloured border
  on one side (a thin orange border all round instead), and no blue, cyan or teal. Orange is the accent, red means danger,
  green only says "online" or "done", the rest is neutral. The teal of `tokens.css` is overridden in `theme.css`.
- Site design (direction 6): `public/css/ui.css` holds the base, navbar,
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
- Home hero loops come from Arffornia_Assets: `line` from `tools/scenes/assembly-line/build.sh hero`, the others from
  `tools/scenes/website-hero/build.sh`. `public/images/hero/<key>/`
  holds `<layout>-<width>.webm` (AV1), `.mp4` (H.264) and `.webp` (still) for `wide` (2.4:1, desktop, 1920/2560/3840)
  and `tall` (13:10, phones, 832/1248); keys in `config('site.hero_scenes')`, widths in `site.hero_widths`.
  The page shows the still (`<picture>`); `resources/js/home.ts` picks layout, width and codec and plays the loop
  over it, never with reduced motion. The loops are framed for the hero CSS crops (`public/css/pages/home.css`);
  the Assets validator (`CROPS`) checks `beehive` and `kiln`, so change both together; check `line` on screenshots at 1024 and 1440. Season, Discord and launcher links are
  in `config/site.php`. The online count pings `MINECRAFT_STATUS_ADDRESS` (Server List Ping, cached 60 s);
  unset, the tile says the status is unavailable.
- Home motion: the load entrance is CSS (`public/css/pages/home-motion.css`, gated by the `motion-ok` class the home
  head sets unless motion is reduced); the scroll reveals are `resources/js/home-motion.ts`, which finds the sections
  by their existing classes (role table `ROLES`, tagged `data-motion` at runtime). Nothing is hidden at rest or
  without JavaScript, a fast scroll or a jump finishes everything, and a reveal replays once its element has gone
  back below the screen (past the 15 % arming margin) and comes up again.
  A new home section needs a `ROLES` entry to animate; `e2e/tests/home-motion.spec.ts` guards the rules.
