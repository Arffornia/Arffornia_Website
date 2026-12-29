import { translator, type Translator } from './i18n.ts';
import { dependents, lineage, moduleProgress, nodeStates, pathTo, splitLinks, stageProgress, targetKey } from './state.ts';
import { fold, rank } from './search.ts';
import { nameColumn, nameSize, placeNames } from './names.ts';
import { contains, edgeBeacon, spread, type Rect } from './beacon.ts';
import { graphTags, graphsTagged, rowOrder } from './tags.ts';
import { graphIcon as graphIconOf, milestoneIcon } from './icons.ts';
import type { Graph, GraphLayout, ItemCount, Locale, Milestone, NodeState, PlayerState, Point, Snapshot } from './types.ts';
import { readableDescription, stageHeading, stageName } from './text.ts';

export interface ViewOptions {
  snapshot: Snapshot & { layout: GraphLayout };
  state?: PlayerState | null;
  locale?: Locale;
  theme?: 'dark' | 'light';
  /** URL of the 3D inventory render of an item, or null when there is none. */
  icon?: (item: string) => string | null;
  /** Display name of an item in the page's language, or null when it is not known: the id is then made readable. */
  itemName?: (item: string) => string | null;
  title?: string;
  /** Called when the viewer's own sun/moon button is used; the host page applies the theme. */
  onThemeChange?: (theme: 'dark' | 'light') => void;
  /** Keep the selected milestone in the URL hash (#m=<key>) so a view can be shared. Default true. */
  deepLink?: boolean;
  /** Show the "Progression · <name>" block in the header. Default true; a host page with its own title turns it off. */
  brand?: boolean;
  /** Show the search button in the toolbar. Default true; a host with its own search field calls openSearch(). */
  searchButton?: boolean;
  /** A small dismissible note shown above the map tools, with an optional link. */
  notice?: { text: string; action?: { label: string; href: string } } | null;
  /** Show the built-in detail panel on selection. Default true; the editor shows its own. */
  panel?: boolean;
  onSelect?: (key: string | null) => void;
  /** Called on a click (not a pan); return true to skip the default selection. */
  onPick?: (hit: PickHit) => boolean;
  /** When it returns true, dragging a milestone moves it instead of panning; onDrop gets where it was dropped. */
  draggable?: () => boolean;
  onDrop?: (key: string, hit: PickHit) => void;
  /** Extra element under the detail panel head, for host actions such as the in-game target button. */
  panelAction?: (key: string, state: NodeState) => HTMLElement | null;
  /** Extra class per milestone key, drawn as `is-mark-<value>` (diff highlights). */
  marks?: Record<string, string>;
  /** The milestone the player targets: orange ring, and a map tool (key T) that flies to it. */
  target?: string | null;
  /** False where the host keeps the Escape key for itself (in game it closes the screen): the key is then not shown. */
  escapeHint?: boolean;
  /** Called when the viewer's own controls change the filter, not after setFilter() or showGraphs(). */
  onFilterChange?: (filter: GraphFilter) => void;
}

/** What is under the pointer: a milestone or a link, and the graph row and stage column of that point. */
export interface PickHit {
  node: string | null;
  edge: { from: string; to: string } | null;
  graph: string | null;
  stage: number | null;
}

export interface ViewTransform {
  x: number;
  y: number;
  k: number;
}

/** The rows on screen: the tag they come from, if any, and the graphs picked, or null for every graph. */
export interface GraphFilter {
  tag: string | null;
  graphs: string[] | null;
}

export interface ViewHandle {
  select(key: string | null): void;
  focus(key: string): void;
  /** Flies to a milestone without selecting it, so the host's own marks stay in view. */
  reveal(key: string): void;
  /** Applies a theme chosen by the host page, without calling onThemeChange back. */
  setTheme(theme: 'dark' | 'light'): void;
  openSearch(): void;
  fit(): void;
  getView(): ViewTransform;
  setView(view: ViewTransform): void;
  /** Shows only these graphs, or every graph with null. */
  showGraphs(keys: string[] | null): void;
  getFilter(): GraphFilter;
  setFilter(filter: GraphFilter): void;
  destroy(): void;
}

const SVG = 'http://www.w3.org/2000/svg';
/** World space kept above the first row for the stage band, which stays pinned to the top of the view. */
const STAGE_HEAD = 36;
const STAGE_BAND = 30;
/** Room between a mod's name and the first column of the map. */
const NAME_GAP = 14;
const MIN_ZOOM = 0.08;
const MAX_ZOOM = 2.5;
const MIN_READABLE_ZOOM = 0.45;
let instances = 0;

type Attrs = Record<string, string | number>;

function svg<K extends keyof SVGElementTagNameMap>(tag: K, attrs: Attrs = {}, parent?: Element): SVGElementTagNameMap[K] {
  const node = document.createElementNS(SVG, tag);
  for (const [k, v] of Object.entries(attrs)) node.setAttribute(k, String(v));
  parent?.appendChild(node);
  return node;
}

function html<K extends keyof HTMLElementTagNameMap>(tag: K, className = '', parent?: Element, text?: string): HTMLElementTagNameMap[K] {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text;
  parent?.appendChild(node);
  return node;
}

function isTyping(target: EventTarget | null): boolean {
  const el = target as HTMLElement | null;
  return !!el && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName));
}

/** A missing render must not show a broken image: swap in the fallback (initials) or nothing. */
function onMissing(img: HTMLImageElement | SVGImageElement, fallback?: () => Node) {
  img.addEventListener('error', () => img.replaceWith(...(fallback ? [fallback()] : [])), { once: true });
}

const ICONS = {
  plus: 'M12 5v14M5 12h14',
  minus: 'M5 12h14',
  fit: 'M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5',
  sun: 'M12 4V2M12 22v-2M4.9 4.9 3.5 3.5M20.5 20.5l-1.4-1.4M4 12H2M22 12h-2M4.9 19.1l-1.4 1.4M20.5 3.5l-1.4 1.4M12 17a5 5 0 1 0 0-10 5 5 0 0 0 0 10z',
  moon: 'M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z',
  close: 'M6 6l12 12M18 6 6 18',
  search: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM20 20l-4-4',
  arrow: 'M5 12h13M13 6l6 6-6 6',
  target: 'M12 19a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM12 2v4M12 18v4M2 12h4M18 12h4M12 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2z',
  check: 'M5 12.5l4.5 4.5L19 7.5',
  chevron: 'M6 9l6 6 6-6',
};

function iconSvg(path: string): SVGSVGElement {
  const s = svg('svg', { viewBox: '0 0 24 24', 'aria-hidden': 'true', class: 'arf-pg__glyph' });
  svg('path', { d: path }, s);
  return s;
}

// Snapshots published before docs ADR 0017 may still carry obtain or craft validations: they complete nothing.
function deliverItems(m: Milestone): ItemCount[] {
  return m.validation?.type === 'deliver' ? m.validation.items : [];
}

export function humanItem(item: string): string {
  const path = item.replace(/^#/, '').split(':')[1] ?? item;
  const last = path.split('/').pop() ?? path;
  return last.split('_').map((w) => w.charAt(0).toUpperCase() + w.slice(1)).join(' ');
}

/** Orthogonal polyline with rounded corners. */
export function roundedPath(points: Point[], radius = 7): string {
  if (points.length === 0) return '';
  let d = `M${points[0].x} ${points[0].y}`;
  for (let i = 1; i < points.length - 1; i++) {
    const p = points[i - 1], c = points[i], n = points[i + 1];
    const r = Math.min(radius, Math.hypot(c.x - p.x, c.y - p.y) / 2, Math.hypot(n.x - c.x, n.y - c.y) / 2);
    const a = { x: c.x - Math.sign(c.x - p.x) * r, y: c.y - Math.sign(c.y - p.y) * r };
    const b = { x: c.x + Math.sign(n.x - c.x) * r, y: c.y + Math.sign(n.y - c.y) * r };
    d += ` L${a.x} ${a.y} Q${c.x} ${c.y} ${b.x} ${b.y}`;
  }
  const last = points[points.length - 1];
  return `${d} L${last.x} ${last.y}`;
}

function wrap(text: string, maxChars: number, maxLines: number): string[] {
  const words = text.split(/\s+/).filter(Boolean);
  const lines: string[] = [];
  let line = '';
  for (const word of words) {
    const next = line ? `${line} ${word}` : word;
    if (next.length <= maxChars || !line) line = next;
    else {
      lines.push(line);
      line = word;
    }
  }
  if (line) lines.push(line);
  if (lines.length > maxLines) {
    const kept = lines.slice(0, maxLines);
    kept[maxLines - 1] = kept[maxLines - 1].slice(0, maxChars - 1).replace(/\s+$/, '') + '…';
    return kept;
  }
  return lines.map((l) => (l.length > maxChars + 4 ? l.slice(0, maxChars) + '…' : l));
}

export function mountProgressionGraph(container: HTMLElement, options: ViewOptions): ViewHandle {
  const { snapshot } = options;
  const layout = snapshot.layout;
  const state = options.state ?? null;
  const tr: Translator = translator(options.locale ?? 'en');
  const iconOf = options.icon ?? (() => null);
  const nameOf = (item: string) => options.itemName?.(item) ?? humanItem(item);
  const N = layout.node;
  const tileX = (N.width - N.tile) / 2;
  const markerPrefix = `arf-pg-${++instances}-arrow`;

  const byKey = new Map(snapshot.milestones.map((m) => [m.key, m]));
  const graphByKey = new Map(snapshot.graphs.map((g) => [g.key, g]));
  const states = nodeStates(snapshot, state);
  const targeted = targetKey(snapshot, options.target);
  const links = splitLinks(snapshot);
  const children = dependents(snapshot);
  const family = lineage(snapshot);
  /** Later-stage requirements per milestone: data errors, shown as a badge and drawn only on hover or selection. */
  const backwardOf = new Map<string, string[]>();
  for (const l of links.backward) backwardOf.set(l.to, [...(backwardOf.get(l.to) ?? []), l.from]);
  const hidden = new Set<string>();
  let selected: string | null = null;
  let hovered: string | null = null;
  const reducedMotion = typeof matchMedia === 'function' && matchMedia('(prefers-reduced-motion: reduce)').matches;

  const graphIcon = (g: Graph) => graphIconOf(g, snapshot.milestones, iconOf);

  container.replaceChildren();
  const root = html('div', 'arf-pg', container);
  root.dataset.theme = options.theme ?? 'dark';
  if (!state) root.classList.add('arf-pg--catalog');

  const top = html('header', 'arf-pg__top', root);
  if (options.brand !== false) {
    const brand = html('div', 'arf-pg__brand', top);
    const name = options.title ?? state?.player?.name;
    html('b', '', brand, name ?? tr.t('title')).title = name ?? '';
    if (!state) html('span', '', brand, tr.t('catalog'));
  }
  renderHeader(top);
  if (!top.childElementCount) top.remove();

  const shownGraphs = snapshot.graphs.filter((g) => layout.graphs[g.key]?.height);
  const tagCounts = graphTags(shownGraphs);
  const toolbar = html('div', 'arf-pg__toolbar', root);
  const modsButton = html('button', 'arf-pg__chip arf-pg__mods', toolbar);
  modsButton.type = 'button';
  modsButton.hidden = shownGraphs.length < 2;
  const menu = html('div', 'arf-pg__menu', toolbar);
  menu.id = `${markerPrefix}-mods`;
  menu.hidden = true;
  menu.setAttribute('role', 'group');
  menu.setAttribute('aria-label', tr.t('mods_label'));
  modsButton.setAttribute('aria-controls', menu.id);
  modsButton.setAttribute('aria-expanded', 'false');
  const tagbar = html('div', 'arf-pg__tagbar', toolbar);
  tagbar.setAttribute('role', 'group');
  tagbar.setAttribute('aria-label', tr.t('tags_label'));
  const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform);
  if (options.searchButton !== false) {
    const search = html('button', 'arf-pg__search', toolbar);
    search.type = 'button';
    search.setAttribute('aria-label', `${tr.t('search_button')} (${isMac ? '⌘' : 'Ctrl'}+K)`);
    search.append(iconSvg(ICONS.search));
    html('span', '', search, tr.t('search_short'));
    html('kbd', '', search, isMac ? '⌘K' : 'Ctrl K');
    search.addEventListener('click', () => openPalette());
  }

  const filterBar = html('div', 'arf-pg__filter', root);
  filterBar.hidden = true;
  filterBar.setAttribute('role', 'status');

  const stage = html('div', 'arf-pg__stage', root);
  const canvas = svg('svg', { class: 'arf-pg__canvas', tabindex: -1, role: 'img', 'aria-label': tr.t('title') }, stage);
  const defs = svg('defs', {}, canvas);
  for (const kind of ['base', 'done', 'in', 'out', 'back']) {
    const m = svg('marker', { id: `${markerPrefix}-${kind}`, viewBox: '0 0 10 10', refX: 9, refY: 5, markerWidth: 6, markerHeight: 6, orient: 'auto-start-reverse' }, defs);
    svg('path', { d: 'M0 1 L9 5 L0 9 z', class: `arf-pg__arrow arf-pg__arrow--${kind}` }, m);
  }
  // Cut at the names, so the map slides under nothing and a hidden milestone cannot be clicked.
  const windowId = `${markerPrefix}-window`;
  const windowRect = svg('rect', { x: 0, y: 0, width: 0, height: 0 }, svg('clipPath', { id: windowId }, defs));
  const mapWindow = svg('g', { 'clip-path': `url(#${windowId})` }, canvas);
  const world = svg('g', { class: 'arf-pg__world' }, mapWindow);
  const namesLayer = html('div', 'arf-pg__names', stage);

  const legend = html('div', 'arf-pg__legend', stage);
  const legendItems: [string, string][] = state
    ? [['done', tr.t('done')], ['available', tr.t('available')], ['locked', tr.t('locked')]]
    : [];
  legendItems.push(['in', tr.t('incoming')], ['out', tr.t('outgoing')]);
  if (links.backward.length) legendItems.push(['back', tr.t('backward')]);
  for (const [kind, label] of legendItems) {
    const item = html('span', `arf-pg__legend-item arf-pg__legend-item--${kind}`, legend);
    html('i', '', item);
    item.append(label);
  }

  if (options.notice) {
    const note = html('aside', 'arf-pg__notice', stage);
    note.setAttribute('role', 'status');
    html('p', '', note, options.notice.text);
    if (options.notice.action) {
      const a = html('a', 'arf-pg__notice-action', note, options.notice.action.label);
      a.href = options.notice.action.href;
    }
    const x = html('button', 'arf-pg__notice-close', note);
    x.type = 'button';
    x.setAttribute('aria-label', tr.t('close'));
    x.append(iconSvg(ICONS.close));
    x.addEventListener('click', () => {
      note.remove();
      placeBeacons();
    });
  }

  const tools = html('div', 'arf-pg__tools', stage);
  const tool = (glyph: string, label: string, onClick: () => void) => {
    const b = html('button', 'arf-pg__tool', tools);
    b.type = 'button';
    b.title = label;
    b.setAttribute('aria-label', label);
    b.append(iconSvg(glyph));
    b.addEventListener('click', onClick);
    return b;
  };
  tool(ICONS.plus, tr.t('zoom_in'), () => zoomBy(1.25));
  tool(ICONS.minus, tr.t('zoom_out'), () => zoomBy(1 / 1.25));
  tool(ICONS.fit, tr.t('fit'), () => fit());
  if (targeted) tool(ICONS.target, tr.t('center_target'), () => focus(targeted)).classList.add('arf-pg__tool--target');
  const themeButton = tool(ICONS.sun, '', () => setTheme(root.dataset.theme === 'dark' ? 'light' : 'dark'));
  themeButton.classList.add('arf-pg__tool--theme');
  syncThemeButton();

  const panel = html('aside', 'arf-pg__panel', stage);
  panel.hidden = true;

  // ---- off-screen beacons ----
  const tutorialKeys = Object.entries(options.marks ?? {}).filter(([key, kind]) => kind === 'tutorial' && byKey.has(key)).map(([key]) => key);
  const beaconKeys = [...new Set([...tutorialKeys, ...(targeted ? [targeted] : [])])];
  const beacons = beaconKeys.map((key) => {
    const m = byKey.get(key)!;
    const kind = tutorialKeys.includes(key) ? 'tutorial' : 'target';
    const el = html('button', `arf-pg__beacon arf-pg__beacon--${kind}`, stage);
    el.type = 'button';
    el.hidden = true;
    el.dataset.key = key;
    el.setAttribute('aria-label', tr.t('beacon_go', { title: tr.text(m.title) }));
    const arrow = iconSvg(ICONS.arrow);
    html('span', 'arf-pg__beacon-arrow', el).append(arrow);
    const text = html('span', 'arf-pg__beacon-text', el);
    html('small', '', text, tr.t(kind === 'tutorial' ? 'beacon_tutorial' : 'beacon_target'));
    html('b', '', text, tr.text(m.title));
    el.addEventListener('click', () => {
      showGraphOf(m);
      flyTo(viewFor(key), () => nodeEls.get(key)?.focus({ preventScroll: true }));
    });
    return { key, el, arrow };
  });
  /** The part of the canvas a milestone must be in to count as seen: under the stage band, above the map tools, left of the panel. */
  function seenArea(): Rect {
    const v = viewport();
    const right = panel.hidden ? v.w : Math.max(v.w / 2, v.w - panel.offsetWidth - 24);
    const note = stage.querySelector<HTMLElement>('.arf-pg__notice');
    const bottom = Math.min(v.h - 58, note ? note.offsetTop - 8 : Infinity);
    return { left: nameColumn(v.w), top: STAGE_BAND, right, bottom: Math.max(STAGE_BAND + 1, bottom) };
  }
  function placeBeacons() {
    if (!beacons.length) return;
    const area = seenArea();
    const placed = [];
    for (const b of beacons) {
      const m = byKey.get(b.key)!;
      if (!rowTop.has(m.graph)) {
        b.el.hidden = true;
        continue;
      }
      const c = nodeCenter(b.key);
      const point = { x: view.x + c.x * view.k, y: view.y + c.y * view.k };
      if (contains(area, point)) {
        b.el.hidden = true;
        continue;
      }
      b.el.hidden = false;
      const size = { w: b.el.offsetWidth, h: b.el.offsetHeight };
      const at = edgeBeacon(point, area, size, 10);
      if (at) placed.push({ ...at, ...size, b });
    }
    spread(placed, area, 6);
    for (const p of placed) {
      p.b.el.style.transform = `translate(${Math.round(p.x - p.w / 2)}px, ${Math.round(p.y - p.h / 2)}px)`;
      p.b.el.dataset.edge = p.edge;
      p.b.el.dataset.angle = String(Math.round(p.angle));
      p.b.arrow.style.transform = `rotate(${p.angle}deg)`;
    }
  }

  // ---- filters: a tag, or the mods picked in the menu ----
  let activeTag: string | null = null;
  function showOnly(keys: string[] | null) {
    hidden.clear();
    if (keys) snapshot.graphs.forEach((g) => !keys.includes(g.key) && hidden.add(g.key));
  }
  // A graph without a row is never on screen: hiding it filters nothing.
  const isFiltered = () => shownGraphs.some((g) => hidden.has(g.key));
  /** The filtered rows whole when they stay readable, else the start of the page. */
  function frame() {
    if (!isFiltered()) return home();
    fit();
    if (view.k < MIN_READABLE_ZOOM) home();
  }
  function applyFilter(byUser = false) {
    if (selected && hidden.has(byKey.get(selected)!.graph)) select(null);
    syncChips();
    draw();
    userMoved = false;
    frame();
    if (byUser) options.onFilterChange?.(currentFilter());
  }
  function clearFilter() {
    activeTag = null;
    showOnly(null);
    applyFilter(true);
    canvas.focus({ preventScroll: true });
  }
  const currentFilter = (): GraphFilter => ({ tag: activeTag, graphs: isFiltered() ? shownGraphs.filter((g) => !hidden.has(g.key)).map((g) => g.key) : null });
  const allChip = html('button', 'arf-pg__chip', tagbar, tr.t('all'));
  allChip.type = 'button';
  allChip.addEventListener('click', clearFilter);
  const chipByGraph = new Map<string, HTMLButtonElement>();
  html('p', 'arf-pg__menu-hint', menu, tr.t('mods_hint'));
  const menuList = html('div', 'arf-pg__menu-list', menu);
  for (const g of [...shownGraphs].sort((a, b) => tr.graph(a).localeCompare(tr.graph(b)))) {
    const chip = html('button', 'arf-pg__chip', menuList);
    chip.type = 'button';
    chip.dataset.graph = g.key;
    chip.title = tr.graph(g);
    const src = graphIcon(g);
    if (src) {
      const img = html('img', '', chip);
      img.src = src;
      img.alt = '';
      onMissing(img);
    }
    html('span', '', chip, tr.graph(g));
    chip.append(iconSvg(ICONS.check));
    chip.addEventListener('click', () => {
      if (!isFiltered() || activeTag) showOnly([g.key]);
      else if (hidden.has(g.key)) hidden.delete(g.key);
      else hidden.add(g.key);
      if (shownGraphs.every((other) => hidden.has(other.key))) showOnly(null);
      activeTag = null;
      applyFilter(true);
    });
    chipByGraph.set(g.key, chip);
  }
  const chipByTag = new Map<string, HTMLButtonElement>();
  for (const { tag, count } of tagCounts) {
    const chip = html('button', 'arf-pg__chip arf-pg__chip--tag', tagbar, tr.tag(tag));
    chip.type = 'button';
    chip.dataset.tag = tag;
    html('small', '', chip, String(count));
    chip.addEventListener('click', () => {
      activeTag = activeTag === tag ? null : tag;
      showOnly(activeTag ? graphsTagged(snapshot.graphs, activeTag) : null);
      applyFilter(true);
    });
    chipByTag.set(tag, chip);
  }
  function syncChips() {
    const filtered = isFiltered();
    const press = (chip: HTMLElement, on: boolean) => {
      chip.classList.toggle('is-on', on);
      chip.setAttribute('aria-pressed', String(on));
    };
    press(allChip, !filtered && !activeTag);
    for (const [tag, chip] of chipByTag) press(chip, tag === activeTag);
    for (const [key, chip] of chipByGraph) press(chip, filtered && !hidden.has(key));
    const picked = shownGraphs.filter((g) => !hidden.has(g.key));
    modsButton.classList.toggle('is-on', filtered && !activeTag);
    modsButton.replaceChildren();
    const only = filtered && !activeTag && picked.length === 1 ? tr.graph(picked[0]) : null;
    const name = only ?? tr.t('mods');
    const count = filtered ? `${picked.length} / ${shownGraphs.length}` : String(shownGraphs.length);
    html('span', '', modsButton, name);
    html('small', '', modsButton, count);
    modsButton.title = only ?? '';
    modsButton.setAttribute('aria-label', `${tr.t('mods_label')}, ${name} ${count}`);
    modsButton.append(iconSvg(ICONS.chevron));
    syncFilterBar(picked);
  }
  function syncFilterBar(picked: Graph[]) {
    // A graph without a goal yet has no row: it is still what was asked for.
    const names = (picked.length ? picked : snapshot.graphs.filter((g) => !hidden.has(g.key))).map((g) => tr.graph(g));
    filterBar.hidden = !isFiltered();
    filterBar.replaceChildren();
    if (filterBar.hidden) return;
    html('span', 'arf-pg__filter-label', filterBar, tr.t('filter_on'));
    const src = picked.length === 1 ? graphIcon(picked[0]) : null;
    if (src) {
      const img = html('img', '', filterBar);
      img.src = src;
      img.alt = '';
      onMissing(img);
    }
    const name = activeTag ? tr.tag(activeTag) : names.length <= 2 ? names.join(', ') : tr.t('filter_more', { first: names.slice(0, 2).join(', '), n: names.length - 2 });
    html('b', '', filterBar, name).title = names.join(', ');
    const clear = html('button', 'arf-pg__filter-clear', filterBar);
    clear.type = 'button';
    clear.append(iconSvg(ICONS.close));
    html('span', '', clear, tr.t('filter_clear'));
    if (options.escapeHint !== false) html('kbd', '', clear, tr.t('key_escape'));
    clear.addEventListener('click', clearFilter);
  }
  function toggleMenu(open: boolean) {
    menu.hidden = !open;
    modsButton.setAttribute('aria-expanded', String(open));
  }
  modsButton.addEventListener('click', () => toggleMenu(!!menu.hidden));
  const onOutside = (e: Event) => {
    const target = e.target as Node;
    if (!menu.hidden && !menu.contains(target) && !modsButton.contains(target)) toggleMenu(false);
  };
  document.addEventListener('pointerdown', onOutside);
  // No relatedTarget: the window lost the focus, or a click landed on plain text of the list.
  const onFocusOut = (e: FocusEvent) => {
    const next = e.relatedTarget as Node | null;
    if (next && !menu.contains(next) && !modsButton.contains(next)) toggleMenu(false);
  };
  menu.addEventListener('focusout', onFocusOut);
  modsButton.addEventListener('focusout', onFocusOut);
  // The tag line is wider than a small window: the wheel moves it sideways. A zoom and a sideways swipe stay the browser's.
  tagbar.addEventListener('wheel', (e) => {
    if (e.ctrlKey || Math.abs(e.deltaX) >= Math.abs(e.deltaY) || tagbar.scrollWidth <= tagbar.clientWidth) return;
    e.preventDefault();
    tagbar.scrollLeft += e.deltaY;
  }, { passive: false });

  // ---- world ----
  const nodeEls = new Map<string, SVGGElement>();
  const edgeEls: { from: string; to: string; el: SVGPathElement }[] = [];
  /** Where a row's milestone coordinates start, and the full band of the row (label band included). */
  const rowTop = new Map<string, number>();
  const rowBand = new Map<string, { top: number; height: number }>();
  const names = new Map<string, HTMLElement>();
  const rows = rowOrder(snapshot);
  let worldHeight = 0;
  const worldWidth = layout.columns.reduce((w, c) => Math.max(w, c.x + c.width), 0);

  function draw() {
    world.replaceChildren();
    nodeEls.clear();
    edgeEls.length = 0;
    rowTop.clear();
    rowBand.clear();
    names.clear();
    namesLayer.replaceChildren();
    namesFor = '';

    const cols = svg('g', { class: 'arf-pg__cols' }, world);
    const rowsLayer = svg('g', { class: 'arf-pg__rows' }, world);
    const edgesLayer = svg('g', { class: 'arf-pg__edges' }, world);
    overlayLayer = svg('g', { class: 'arf-pg__overlay' }, world);
    const nodesLayer = svg('g', { class: 'arf-pg__nodes' }, world);

    let y = STAGE_HEAD;
    for (const key of rows) {
      const lg = layout.graphs[key];
      if (!lg?.height || hidden.has(key)) continue;
      const g = graphByKey.get(key)!;
      const name = html('div', 'arf-pg__name', namesLayer);
      name.dataset.graph = key;
      const src = graphIcon(g);
      if (src) {
        const img = html('img', '', name);
        img.src = src;
        img.alt = '';
        onMissing(img);
      }
      html('span', '', name, tr.graph(g));
      names.set(key, name);
      rowBand.set(key, { top: y, height: lg.height });
      rowTop.set(key, y);
      svg('line', { class: 'arf-pg__row-rule', x1: 0, x2: worldWidth, y1: y, y2: y }, rowsLayer);
      y += lg.height;

      const top = rowTop.get(key)!;
      for (const e of lg.edges) {
        const from = lg.nodes[e.from], to = lg.nodes[e.to];
        if (!from || !to || e.points.length < 2) continue;
        const pts = e.points.map((p) => ({ x: p.x, y: p.y + top }));
        pts.unshift({ x: from.x + tileX + N.tile, y: pts[0].y });
        pts.push({ x: to.x + tileX, y: pts[pts.length - 1].y });
        const path = svg('path', { class: 'arf-pg__edge', d: roundedPath(pts) }, edgesLayer);
        path.dataset.from = e.from;
        path.dataset.to = e.to;
        edgeEls.push({ from: e.from, to: e.to, el: path });
        if (options.onPick) {
          const hit = svg('path', { class: 'arf-pg__edge-hit', d: path.getAttribute('d')! }, edgesLayer);
          hit.dataset.from = e.from;
          hit.dataset.to = e.to;
        }
        for (const j of e.junctions ?? []) svg('circle', { class: 'arf-pg__junction', cx: j.x, cy: j.y + top, r: 3 }, edgesLayer).dataset.from = e.from;
      }

      for (const [mk, pos] of Object.entries(lg.nodes)) {
        const m = byKey.get(mk);
        if (m) nodesLayer.append(drawNode(m, pos.x, pos.y + top));
      }
    }
    worldHeight = y;

    for (const [i, c] of layout.columns.entries()) {
      const current = state?.open_stage === c.stage;
      svg('rect', { class: `arf-pg__col${i % 2 ? ' is-odd' : ''}${current ? ' is-current' : ''}`, x: c.x, y: 0, width: c.width, height: worldHeight }, cols);
    }
    drawStageBand();
    applyClasses();
    placeNameLabels();
    placeBeacons();
  }

  /** Stage names pinned to the top of the view, over the columns they name, whatever the vertical scroll. */
  const band = svg('g', { class: 'arf-pg__band' }, canvas);
  const bandLabelsByStage = new Map<number, SVGTextElement>();
  function drawStageBand() {
    band.replaceChildren();
    bandLabelsByStage.clear();
    svg('rect', { class: 'arf-pg__band-bg', x: 0, y: 0, width: '100%', height: STAGE_BAND }, band);
    for (const c of layout.columns) {
      const current = state?.open_stage === c.stage;
      const label = svg('text', { class: `arf-pg__col-label${current ? ' is-current' : ''}`, y: STAGE_BAND / 2 + 5, 'text-anchor': 'middle' }, band);
      const s = snapshot.stages.find((st) => st.number === c.stage);
      label.textContent = tr.t('stage', { n: c.stage }).toUpperCase();
      if (s) svg('title', {}, label).textContent = stageHeading(tr.t('stage', { n: s.number }), s.number, tr.text(s.name));
      bandLabelsByStage.set(c.stage, label);
    }
    placeStageBand();
  }
  function placeStageBand() {
    const v = viewport();
    for (const c of layout.columns) {
      const label = bandLabelsByStage.get(c.stage);
      if (!label) continue;
      const left = view.x + c.x * view.k, right = left + c.width * view.k;
      // Centred on the part of the column in view, so a column wider than the view keeps its name on screen.
      const from = Math.max(left, windowLeft(v.w));
      const x = (from + Math.min(right, v.w)) / 2;
      label.setAttribute('x', String(x));
      label.style.display = right - left < 90 || Math.min(right, v.w) - from < 90 ? 'none' : '';
    }
  }
  /** Where the map starts on screen: at the names once it reaches them, else where the first column is. */
  function windowLeft(width: number): number {
    return Math.max(nameColumn(width), Math.min(view.x, width));
  }
  /** Zoom and width the names were last sized for: reading their height back at every pan step would be slow. */
  let namesFor = '';
  const nameHeights = new Map<string, number>();
  function placeNameLabels() {
    const v = viewport();
    const left = windowLeft(v.w);
    for (const [k, value] of Object.entries({ x: left, width: Math.max(0, v.w - left), height: v.h })) windowRect.setAttribute(k, String(value));
    const beside = left - NAME_GAP;
    const sizedFor = `${view.k} ${v.w} ${Math.round(beside)}`;
    if (sizedFor !== namesFor) {
      namesFor = sizedFor;
      for (const [key, el] of names) {
        el.style.fontSize = `${nameSize(rowBand.get(key)!.height * view.k, v.w)}px`;
        el.style.maxWidth = `${Math.min(beside - 8, 420)}px`;
      }
      for (const [key, el] of names) nameHeights.set(key, el.offsetHeight);
    }
    const keys = [...names.keys()];
    const centres = placeNames(keys.map((key) => {
      const row = rowBand.get(key)!;
      const top = view.y + row.top * view.k;
      return { top, bottom: top + row.height * view.k, height: nameHeights.get(key)! };
    }), { top: STAGE_BAND + 4, bottom: mapFloor(v.h) });
    keys.forEach((key, i) => {
      const el = names.get(key)!;
      const y = centres[i];
      el.style.visibility = y === null ? 'hidden' : '';
      if (y !== null) el.style.transform = `translate(${Math.round(beside)}px, ${Math.round(y)}px) translate(-100%, -50%)`;
    });
  }

  let overlayLayer: SVGGElement | null = null;

  /** Orthogonal route around both milestones (left side, then a lane under their captions), like the other links. */
  function backwardPath(from: string, to: string): string {
    const a = nodeCenter(from), b = nodeCenter(to);
    const ax = a.x - N.width / 2 - 6, bx = b.x - N.width / 2 - 6;
    const lane = Math.max(a.y, b.y) - N.tile / 2 + N.height + 8;
    return roundedPath([
      { x: a.x - N.tile / 2, y: a.y },
      { x: ax, y: a.y },
      { x: ax, y: lane },
      { x: bx, y: lane },
      { x: bx, y: b.y },
      { x: b.x - N.tile / 2 - 1, y: b.y },
    ], 9);
  }

  function drawBackward(active: string | null) {
    if (!overlayLayer) return;
    overlayLayer.replaceChildren();
    if (!active) return;
    const pairs = links.backward.filter((l) => l.to === active || l.from === active);
    for (const l of pairs) {
      if (!nodeEls.has(l.from) || !nodeEls.has(l.to)) continue;
      svg('path', { class: 'arf-pg__edge arf-pg__edge--back', d: backwardPath(l.from, l.to), 'marker-end': `url(#${markerPrefix}-back)` }, overlayLayer);
    }
  }

  function nodeCenter(key: string): Point {
    const m = byKey.get(key)!;
    const top = rowTop.get(m.graph) ?? 0;
    const p = layout.graphs[m.graph].nodes[key];
    return { x: p.x + N.width / 2, y: p.y + top + N.tile / 2 };
  }

  function drawNode(m: Milestone, x: number, y: number): SVGGElement {
    const st: NodeState = states.get(m.key) ?? 'neutral';
    const mark = options.marks?.[m.key] ?? (m.key === targeted ? 'target' : undefined);
    const g = svg('g', { class: `arf-pg__node is-${st}${mark ? ` is-mark-${mark}` : ''}`, transform: `translate(${x} ${y})`, tabindex: 0, role: 'button' });
    g.dataset.key = m.key;
    g.setAttribute('aria-label', tr.text(m.title));
    svg('rect', { class: 'arf-pg__hit', x: 0, y: 0, width: N.width, height: N.height, rx: 10 }, g);
    svg('rect', { class: 'arf-pg__glow', x: tileX - 4, y: -4, width: N.tile + 8, height: N.tile + 8, rx: 13 }, g);
    svg('rect', { class: 'arf-pg__tile', x: tileX, y: 0, width: N.tile, height: N.tile, rx: 10 }, g);
    const src = milestoneIcon(m, iconOf);
    const initials = () => {
      const t = svg('text', { class: 'arf-pg__fallback', x: N.width / 2, y: N.tile / 2 + 5, 'text-anchor': 'middle' });
      t.textContent = tr.text(m.title).slice(0, 2).toUpperCase();
      return t;
    };
    if (src) onMissing(svg('image', { class: 'arf-pg__icon', href: src, x: tileX + 6, y: 6, width: N.tile - 12, height: N.tile - 12 }, g), initials);
    else g.append(initials());
    if (st === 'done') {
      svg('circle', { class: 'arf-pg__badge', cx: tileX + N.tile - 2, cy: 2, r: 8 }, g);
      svg('path', { class: 'arf-pg__badge-mark', d: `M${tileX + N.tile - 6} 2.5 l3 3 l5 -6` }, g);
    }
    if (m.requires.some((k) => byKey.get(k) && byKey.get(k)!.graph !== m.graph)) {
      svg('circle', { class: 'arf-pg__cross', cx: tileX + 2, cy: 2, r: 5 }, g);
    }
    const errors = backwardOf.get(m.key);
    if (errors) {
      const warn = svg('g', { class: 'arf-pg__warn', transform: `translate(${tileX + 2} ${N.tile - 2})` }, g);
      svg('circle', { r: 8 }, warn);
      svg('text', { y: 4, 'text-anchor': 'middle' }, warn).textContent = '!';
      svg('title', {}, warn).textContent = errors.map((k) => backwardTip(k, m)).join('\n');
    }
    const lines = wrap(tr.text(m.title), 17, 2);
    const caption = svg('text', { class: 'arf-pg__caption', x: N.width / 2, y: N.tile + 16, 'text-anchor': 'middle' }, g);
    lines.forEach((line, i) => {
      svg('tspan', { x: N.width / 2, dy: i === 0 ? 0 : 13 }, caption).textContent = line;
    });
    svg('title', {}, g).textContent = tr.text(m.title);
    nodeEls.set(m.key, g);
    return g;
  }

  function backwardTip(requiredKey: string, m: Milestone): string {
    const r = byKey.get(requiredKey)!;
    return tr.t('backward_tip', { title: tr.text(r.title), from: r.stage, to: m.stage });
  }

  function applyClasses() {
    const active = hovered ?? selected;
    const up = active ? family.upstream(active) : null;
    const down = active ? family.downstream(active) : null;
    for (const [key, el] of nodeEls) {
      el.classList.toggle('is-selected', key === selected);
      el.classList.toggle('is-active', key === active);
      el.classList.toggle('is-upstream', !!up?.has(key));
      el.classList.toggle('is-downstream', !!down?.has(key));
    }
    for (const e of edgeEls) {
      const done = states.get(e.from) === 'done' && states.get(e.to) === 'done';
      const isIn = !!active && !!up && up.has(e.from) && (e.to === active || up.has(e.to));
      const isOut = !!active && !!down && down.has(e.to) && (e.from === active || down.has(e.from));
      e.el.classList.toggle('is-done', done);
      e.el.classList.toggle('is-in', isIn);
      e.el.classList.toggle('is-out', isOut);
      e.el.classList.toggle('is-faded', !!active && !isIn && !isOut);
      const kind = isIn ? 'in' : isOut ? 'out' : done ? 'done' : 'base';
      e.el.setAttribute('marker-end', `url(#${markerPrefix}-${kind})`);
    }
    root.classList.toggle('has-focus', !!active);
    root.classList.toggle('has-selection', !!selected);
    drawBackward(active);
  }

  // ---- header ----
  function renderHeader(parent: HTMLElement) {
    if (!state) return;
    const progress = stageProgress(snapshot, state);
    if (!progress) return;
    const last = snapshot.stages.every((s) => s.number <= progress.stage.number);
    const next = progress.stage.number + 1;
    const pct = Math.round(progress.stage.threshold * 100);
    const mod = moduleProgress(progress.stage, state);
    const allDone = progress.done === progress.total;

    const w1 = html('section', `arf-pg__widget arf-pg__widget--stage${progress.thresholdMet ? ' is-ready' : ''}`, parent);
    const h1 = html('h2', '', w1, tr.t('stage', { n: progress.stage.number }));
    html('small', '', h1, `/ ${snapshot.stages.length}`);
    const name = stageName(tr.t('stage', { n: progress.stage.number }), progress.stage.number, tr.text(progress.stage.name));
    if (name) html('span', 'arf-pg__stage-name', w1, name).title = name;
    const bar = html('div', 'arf-pg__bar', w1);
    html('i', '', bar).style.width = `${progress.total ? (100 * progress.done) / progress.total : 0}%`;
    if (!last) html('span', 'arf-pg__tick', bar).style.left = `${pct}%`;
    html('strong', '', w1, tr.t('milestones', { done: progress.done, total: progress.total }));
    const left = progress.needed - progress.done;
    let hint: string;
    if (last) {
      hint = allDone ? tr.t('stage_all_done') : tr.t('stage_last');
      w1.title = hint;
    } else {
      const deliver = mod.length > 0;
      hint = progress.thresholdMet ? tr.t(deliver ? 'ready_deliver' : 'ready') : tr.t(deliver ? 'left_deliver' : 'left', { left });
      w1.title = progress.thresholdMet ? tr.t('threshold_met', { pct, next }) : tr.t(left === 1 ? 'threshold_left_one' : 'threshold_left', { left, pct, next });
    }
    html('p', 'arf-pg__hint', w1, hint);
    if (last && mod.length === 0) return;

    const w2 = html('section', `arf-pg__widget arf-pg__widget--module${mod.length === 1 ? ' is-single' : ''}`, parent);
    if (last) w2.title = tr.t('module_hint_last');
    else w2.title = mod.length ? tr.t('module_hint', { next }) : tr.t('module_empty');
    const label = html('h2', '', w2);
    if (!last) html('span', 'arf-pg__wide', label, tr.t('module_for', { next }));
    html('span', last ? '' : 'arf-pg__narrow', label, tr.t('module'));
    if (mod.length === 0) {
      html('p', 'arf-pg__hint', w2, tr.t('module_later'));
      return;
    }
    for (const d of mod) {
      const row = html('div', `arf-pg__delivery${d.have >= d.need ? ' is-full' : ''}`, w2);
      row.title = `${nameOf(d.item)} · ${tr.number(d.have)} / ${tr.number(d.need)}`;
      const src = iconOf(d.item);
      if (src) {
        const img = html('img', '', row);
        img.src = src;
        img.alt = nameOf(d.item);
        onMissing(img, () => html('span', 'arf-pg__delivery-fallback', undefined, nameOf(d.item).slice(0, 2)));
      } else html('span', 'arf-pg__delivery-fallback', row, nameOf(d.item).slice(0, 2));
      html('span', 'arf-pg__delivery-name', row, nameOf(d.item));
      const count = html('span', 'arf-pg__count', row);
      html('span', 'arf-pg__count-full', count, `${tr.number(d.have)} / ${tr.number(d.need)}`);
      html('span', 'arf-pg__count-short', count, `${tr.shortNumber(d.have)}/${tr.shortNumber(d.need)}`);
      html('i', '', html('div', 'arf-pg__bar', row)).style.width = `${(100 * d.have) / d.need}%`;
    }
  }

  // ---- detail panel ----
  function itemRow(parent: HTMLElement, item: string, extra?: string) {
    const row = html('li', 'arf-pg__item', parent);
    const src = iconOf(item);
    if (src) {
      const img = html('img', '', row);
      img.src = src;
      img.alt = '';
      onMissing(img, () => html('span', 'arf-pg__item-fallback', undefined, nameOf(item).slice(0, 2)));
    } else html('span', 'arf-pg__item-fallback', row, nameOf(item).slice(0, 2));
    const label = html('span', '', row, nameOf(item));
    label.title = item;
    if (extra) html('small', '', row, extra);
  }

  function milestoneRow(parent: HTMLElement, m: Milestone, from: Milestone) {
    const row = html('li', '', parent);
    const b = html('button', `arf-pg__link is-${states.get(m.key) ?? 'neutral'}`, row, tr.text(m.title));
    b.type = 'button';
    if (m.graph !== from.graph) html('small', '', b, ` · ${tr.t('other_graph', { graph: tr.graph(graphByKey.get(m.graph)) })}`);
    b.addEventListener('click', () => focus(m.key));
  }

  function renderPanel() {
    if (options.panel === false) return;
    panel.replaceChildren();
    const m = selected ? byKey.get(selected) : undefined;
    panel.hidden = !m;
    if (!m) return;
    const st = states.get(m.key) ?? 'neutral';
    const close = html('button', 'arf-pg__close', panel);
    close.type = 'button';
    close.title = tr.t('close');
    close.setAttribute('aria-label', tr.t('close'));
    close.append(iconSvg(ICONS.close));
    close.addEventListener('click', () => select(null));

    const head = html('div', 'arf-pg__panel-head', panel);
    const tile = html('div', `arf-pg__panel-tile is-${st}`, head);
    const initials = () => html('span', 'arf-pg__panel-initials', undefined, tr.text(m.title).slice(0, 2).toUpperCase());
    const src = milestoneIcon(m, iconOf);
    if (src) {
      const img = html('img', '', tile);
      img.src = src;
      img.alt = '';
      onMissing(img, initials);
    } else tile.append(initials());
    const titles = html('div', '', head);
    html('h3', '', titles, tr.text(m.title));
    html('p', 'arf-pg__meta', titles, `${tr.graph(graphByKey.get(m.graph))} · ${tr.t('stage_of', { n: m.stage })}`);
    if (st !== 'neutral') html('span', `arf-pg__state is-${st}`, titles, tr.t(st));
    const action = options.panelAction?.(m.key, st);
    if (action) panel.append(action);
    if (m.description) html('p', 'arf-pg__desc', panel, readableDescription(tr.text(m.description), nameOf));

    const errors = backwardOf.get(m.key);
    if (errors) {
      html('h4', 'arf-pg__errors-title', panel, tr.t('data_errors'));
      const list = html('ul', 'arf-pg__list arf-pg__errors', panel);
      for (const k of errors) html('li', '', list, backwardTip(k, m));
    }

    const section = (title: string) => {
      html('h4', '', panel, title);
      return html('ul', 'arf-pg__list', panel);
    };
    const deliver = deliverItems(m);
    if (deliver.length === 0) html('p', 'arf-pg__hint', panel, tr.t('validate_none'));
    else {
      const list = section(tr.t('validate_deliver'));
      for (const i of deliver) itemRow(list, i.item, `× ${tr.number(i.count)}`);
    }
    const unlocks = section(tr.t('unlocks'));
    if (m.unlocks.length === 0) html('li', 'arf-pg__none', unlocks, tr.t('nothing'));
    for (const u of m.unlocks) itemRow(unlocks, u.item, tr.t(`gate_${u.gate_mode}`));
    const reqs = m.requires.map((k) => byKey.get(k)).filter((x): x is Milestone => !!x);
    const reqList = section(tr.t('requires'));
    if (reqs.length === 0) html('li', 'arf-pg__none', reqList, tr.t('nothing'));
    for (const r of reqs) milestoneRow(reqList, r, m);
    const next = children.get(m.key) ?? [];
    const nextList = section(tr.t('leads_to'));
    if (next.length === 0) html('li', 'arf-pg__none', nextList, tr.t('nothing'));
    for (const n of next) milestoneRow(nextList, n, m);

    if (state && st !== 'done') {
      const path = pathTo(snapshot, state, m.key);
      const list = section(tr.t('path'));
      if (path.length === 0) html('li', 'arf-pg__none', list, tr.t('path_ready'));
      else {
        html('li', 'arf-pg__path-count', list, tr.t(path.length === 1 ? 'path_left_one' : 'path_left', { n: path.length }));
        for (const step of path.slice(0, 8)) milestoneRow(list, step, m);
        if (path.length > 8) html('li', 'arf-pg__none', list, tr.t('path_more', { n: path.length - 8 }));
      }
    }
  }

  function select(key: string | null) {
    selected = key && byKey.has(key) ? key : null;
    applyClasses();
    renderPanel();
    placeBeacons();
    writeHash();
    options.onSelect?.(selected);
  }

  // ---- deep link ----
  const deepLink = options.deepLink !== false && typeof location !== 'undefined' && typeof history !== 'undefined';
  function readHash(): string | null {
    if (!deepLink) return null;
    const match = /(?:^#|&)m=([^&]+)/.exec(location.hash);
    return match ? decodeURIComponent(match[1]) : null;
  }
  function writeHash() {
    if (!deepLink) return;
    const url = selected ? `#m=${encodeURIComponent(selected)}` : location.pathname + location.search;
    if ((selected ? url : '') === location.hash) return;
    history.replaceState(history.state, '', url);
  }

  // ---- pan and zoom ----
  const view = { x: 0, y: 0, k: 1 };
  // Any other view change bumps this, or the running flight would overwrite it on its next frame.
  let flight = 0;
  function applyView() {
    world.setAttribute('transform', `translate(${view.x} ${view.y}) scale(${view.k})`);
    placeStageBand();
    placeNameLabels();
    placeBeacons();
  }
  function viewport() {
    const r = canvas.getBoundingClientRect();
    return { w: r.width || 800, h: r.height || 600, left: r.left, top: r.top };
  }
  function zoomAt(factor: number, cx: number, cy: number) {
    userMoved = true;
    flight++;
    const k = Math.min(MAX_ZOOM, Math.max(MIN_ZOOM, view.k * factor));
    view.x = cx - ((cx - view.x) * k) / view.k;
    view.y = cy - ((cy - view.y) * k) / view.k;
    view.k = k;
    applyView();
  }
  function zoomBy(factor: number) {
    const v = viewport();
    zoomAt(factor, v.w / 2, v.h / 2);
  }
  /** The legend and the map tools cover what is lower than this. */
  function mapFloor(height: number): number {
    return legend.offsetHeight ? legend.offsetTop - 6 : height - 56;
  }
  function fit() {
    flight++;
    const v = viewport();
    const pad = 24;
    const room = v.w - nameColumn(v.w);
    const floor = mapFloor(v.h);
    const k = Math.min(MAX_ZOOM, Math.max(MIN_ZOOM, Math.min((room - pad) / worldWidth, (floor - pad) / Math.max(worldHeight, 1))));
    view.k = k;
    view.x = v.w - room + (room - worldWidth * k) / 2;
    view.y = Math.max(pad, (floor - worldHeight * k) / 2);
    applyView();
  }
  /**
   * Readable start: the open stage (or the first stage a shown row reaches) at the left, its first row
   * at the top, at a zoom where captions are legible.
   */
  function home() {
    flight++;
    const v = viewport();
    const shown = snapshot.milestones.filter((m) => rowTop.has(m.graph));
    // A tag filter can leave the open stage empty: then start where the shown rows start.
    const start = shown.some((m) => m.stage === state?.open_stage) ? state!.open_stage : Math.min(...shown.map((m) => m.stage));
    const col = layout.columns.find((c) => c.stage === start) ?? layout.columns[0];
    view.k = 0.85;
    const left = nameColumn(v.w);
    if (worldWidth * view.k <= v.w - left) view.x = left + (v.w - left - worldWidth * view.k) / 2;
    else view.x = Math.max(v.w - worldWidth * view.k - 16, left - Math.max(0, col.x - 150) * view.k);
    const firstRow = rows.find((key) => rowTop.has(key) && shown.some((m) => m.graph === key && m.stage === col.stage));
    const top = firstRow ? rowBand.get(firstRow)!.top : STAGE_HEAD;
    view.y = STAGE_BAND + 6 - top * view.k;
    applyView();
  }

  /** Smooth pan and zoom to a target view; a jump when the visitor prefers reduced motion. */
  function flyTo(target: { x: number; y: number; k: number }, done?: () => void) {
    userMoved = true;
    const id = ++flight;
    if (reducedMotion || typeof requestAnimationFrame !== 'function') {
      Object.assign(view, target);
      applyView();
      done?.();
      return;
    }
    const v = viewport();
    const centre = (w: { x: number; y: number; k: number }) => ({ x: (v.w / 2 - w.x) / w.k, y: (v.h / 2 - w.y) / w.k });
    const c0 = centre(view), c1 = centre(target);
    const k0 = view.k;
    const distance = Math.hypot(c1.x - c0.x, c1.y - c0.y) * Math.min(k0, target.k);
    const t0 = performance.now();
    const duration = 560;
    const ease = (t: number) => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);
    const step = (now: number) => {
      if (id !== flight) return;
      const t = Math.min(1, (now - t0) / duration);
      const e = ease(t);
      // Long trips zoom out a little mid-flight, so the eye keeps its bearings.
      const dip = 1 - 0.3 * Math.sin(Math.PI * e) * Math.min(1, distance / 1200);
      const k = (k0 + (target.k - k0) * e) * dip;
      const cx = c0.x + (c1.x - c0.x) * e, cy = c0.y + (c1.y - c0.y) * e;
      view.k = k;
      view.x = v.w / 2 - cx * k;
      view.y = v.h / 2 - cy * k;
      applyView();
      if (t < 1) requestAnimationFrame(step);
      else {
        Object.assign(view, target);
        applyView();
        done?.();
      }
    };
    requestAnimationFrame(step);
  }

  function viewFor(key: string) {
    const c = nodeCenter(key);
    const v = viewport();
    const panelSpace = v.w > 900 ? 380 : 0;
    const k = Math.max(view.k, 0.9);
    return { k, x: (nameColumn(v.w) + v.w - panelSpace) / 2 - c.x * k, y: v.h / 2 - c.y * k };
  }

  function showGraphOf(m: Milestone) {
    if (hidden.has(m.graph)) {
      hidden.delete(m.graph);
      activeTag = null;
      syncChips();
      draw();
      options.onFilterChange?.(currentFilter());
    }
  }

  function reveal(key: string) {
    const m = byKey.get(key);
    if (!m) return;
    showGraphOf(m);
    flyTo(viewFor(key));
  }

  function focus(key: string, animate = true) {
    const m = byKey.get(key);
    if (!m) return;
    showGraphOf(m);
    select(key);
    const target = viewFor(key);
    if (animate) flyTo(target);
    else {
      Object.assign(view, target);
      applyView();
    }
    nodeEls.get(key)?.focus({ preventScroll: true });
  }

  function flyToStage(stageNumber: number) {
    const col = layout.columns.find((c) => c.stage === stageNumber);
    if (!col) return;
    const v = viewport();
    const k = Math.max(view.k, 0.75);
    flyTo({ k, x: (nameColumn(v.w) + v.w) / 2 - (col.x + col.width / 2) * k, y: 12 });
  }

  function hitAt(clientX: number, clientY: number, target: Element | null): PickHit {
    const v = viewport();
    const wx = (clientX - v.left - view.x) / view.k;
    // Left of the map are the names, not the stage cut off under them.
    const onNames = clientX - v.left < windowLeft(v.w);
    const wy = (clientY - v.top - view.y) / view.k;
    const node = (target?.closest?.('.arf-pg__node') as SVGGElement | null)?.dataset.key ?? null;
    const edgeEl = target?.closest?.('.arf-pg__edge-hit') as SVGPathElement | null;
    const edge = edgeEl?.dataset.from && edgeEl.dataset.to ? { from: edgeEl.dataset.from, to: edgeEl.dataset.to } : null;
    const column = onNames ? undefined : layout.columns.find((c) => wx >= c.x && wx < c.x + c.width);
    let graph: string | null = null;
    for (const [key, band] of rowBand) {
      if (wy >= band.top && wy < band.top + band.height) graph = key;
    }
    return { node, edge, graph, stage: column?.stage ?? null };
  }

  let drag: { id: number; x: number; y: number; moved: boolean; node: SVGGElement | null; ox: number; oy: number } | null = null;
  const onPointerDown = (e: PointerEvent) => {
    if (e.button !== 0) return;
    const node = options.draggable?.() ? ((e.target as Element).closest?.('.arf-pg__node') as SVGGElement | null) : null;
    drag = { id: e.pointerId, x: e.clientX, y: e.clientY, moved: false, node, ox: e.clientX, oy: e.clientY };
  };
  const onPointerMove = (e: PointerEvent) => {
    if (!drag || drag.id !== e.pointerId) return;
    const dx = e.clientX - drag.x, dy = e.clientY - drag.y;
    if (!drag.moved && Math.hypot(dx, dy) < 4) return;
    if (!drag.moved) canvas.setPointerCapture(e.pointerId);
    drag.moved = true;
    if (drag.node) {
      const key = drag.node.dataset.key!;
      const m = byKey.get(key)!;
      const p = layout.graphs[m.graph].nodes[key];
      const top = rowTop.get(m.graph) ?? 0;
      drag.node.setAttribute('transform', `translate(${p.x + (e.clientX - drag.ox) / view.k} ${p.y + top + (e.clientY - drag.oy) / view.k})`);
      drag.node.classList.add('is-dragging');
      return;
    }
    userMoved = true;
    flight++;
    view.x += dx;
    view.y += dy;
    drag.x = e.clientX;
    drag.y = e.clientY;
    applyView();
    stage.classList.add('is-panning');
  };
  const onPointerUp = (e: PointerEvent) => {
    if (!drag || drag.id !== e.pointerId) return;
    const { moved, node: dragged } = drag;
    drag = null;
    stage.classList.remove('is-panning');
    if (moved && dragged) {
      const key = dragged.dataset.key!;
      const m = byKey.get(key)!;
      const p = layout.graphs[m.graph].nodes[key];
      dragged.setAttribute('transform', `translate(${p.x} ${p.y + (rowTop.get(m.graph) ?? 0)})`);
      dragged.classList.remove('is-dragging');
      options.onDrop?.(key, hitAt(e.clientX, e.clientY, null));
      return;
    }
    if (moved) return;
    const hit = hitAt(e.clientX, e.clientY, e.target as Element);
    if (options.onPick?.(hit)) return;
    select(hit.node);
  };
  const onPointerOver = (e: PointerEvent) => {
    if (drag?.moved) return;
    const node = (e.target as Element).closest?.('.arf-pg__node') as SVGGElement | null;
    const key = node?.dataset.key ?? null;
    if (key === hovered) return;
    hovered = key;
    applyClasses();
  };
  const onPointerLeave = () => {
    if (hovered === null) return;
    hovered = null;
    applyClasses();
  };
  const onWheel = (e: WheelEvent) => {
    e.preventDefault();
    const v = viewport();
    zoomAt(Math.exp(-e.deltaY * 0.0015), e.clientX - v.left, e.clientY - v.top);
  };
  /** Arrow keys walk the graph from the selection: left to a requirement, right to a dependent, up and down in the stage column. */
  function neighbour(key: string, direction: string): string | null {
    const m = byKey.get(key)!;
    const visible = (k: string) => nodeEls.has(k);
    if (direction === 'ArrowLeft') return m.requires.find(visible) ?? null;
    if (direction === 'ArrowRight') return (children.get(key) ?? []).map((c) => c.key).find(visible) ?? null;
    const column = snapshot.milestones
      .filter((o) => o.graph === m.graph && o.stage === m.stage && visible(o.key))
      .sort((a, b) => nodeCenter(a.key).y - nodeCenter(b.key).y);
    const i = column.findIndex((o) => o.key === key);
    const j = direction === 'ArrowUp' ? i - 1 : i + 1;
    return column[j]?.key ?? null;
  }
  const onKey = (e: KeyboardEvent) => {
    const target = e.target as Element;
    if (target.closest?.('.arf-pg__palette')) return;
    if (e.key.startsWith('Arrow') && menu.contains(target)) return;
    if ((e.key === 'Enter' || e.key === ' ') && target.classList?.contains('arf-pg__node')) {
      e.preventDefault();
      select((target as SVGGElement).dataset.key ?? null);
    } else if (selected && ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(e.key)) {
      const next = neighbour(selected, e.key);
      e.preventDefault();
      if (next) focus(next);
    }
  };
  const onGlobalKey = (e: KeyboardEvent) => {
    if ((e.ctrlKey || e.metaKey) && !e.altKey && e.key.toLowerCase() === 'k' && root.isConnected) {
      e.preventDefault();
      if (palette.hidden) openPalette();
      else closePalette();
    } else if (e.key === 'Escape' && !e.defaultPrevented && root.isConnected && palette.hidden) {
      // From the page itself too: after Ctrl+K nothing in the graph has the focus.
      if (e.target !== document.body && !root.contains(e.target as Node)) return;
      if (menu.hidden && !selected && !isFiltered()) return;
      // The key did something here: the host must not also leave the page.
      e.preventDefault();
      if (!menu.hidden) {
        toggleMenu(false);
        modsButton.focus();
      } else if (selected) select(null);
      else clearFilter();
    } else if (targeted && e.key.toLowerCase() === 't' && !e.ctrlKey && !e.metaKey && !e.altKey && root.isConnected && palette.hidden && !isTyping(e.target)) {
      e.preventDefault();
      focus(targeted);
    }
  };
  canvas.addEventListener('pointerdown', onPointerDown);
  canvas.addEventListener('pointermove', onPointerMove);
  canvas.addEventListener('pointerup', onPointerUp);
  canvas.addEventListener('pointercancel', () => (drag = null));
  canvas.addEventListener('wheel', onWheel, { passive: false });
  canvas.addEventListener('pointerover', onPointerOver);
  canvas.addEventListener('pointerleave', onPointerLeave);
  root.addEventListener('keydown', onKey);
  document.addEventListener('keydown', onGlobalKey);

  // ---- command palette (Ctrl+K / Cmd+K) ----
  type Entry =
    | { kind: 'milestone'; label: string; meta: string; key: string; icon: string | null }
    | { kind: 'item'; label: string; meta: string; key: string; icon: string | null }
    | { kind: 'graph'; label: string; meta: string; graph: string; icon: string | null }
    | { kind: 'stage'; label: string; meta: string; stage: number; icon: null };

  const entries: Entry[] = [];
  for (const m of snapshot.milestones) {
    entries.push({ kind: 'milestone', label: tr.text(m.title), meta: `${tr.graph(graphByKey.get(m.graph))} · ${tr.t('stage_of', { n: m.stage })}`, key: m.key, icon: milestoneIcon(m, iconOf) });
  }
  const itemHome = new Map<string, Milestone>();
  for (const m of snapshot.milestones) {
    const items = [...m.unlocks.map((u) => u.item), ...deliverItems(m).map((i) => i.item)];
    for (const item of items) {
      const known = itemHome.get(item);
      if (!item.startsWith('#') && (!known || m.stage < known.stage)) itemHome.set(item, m);
    }
  }
  for (const [item, m] of itemHome) {
    entries.push({ kind: 'item', label: nameOf(item), meta: tr.t('item_in', { title: tr.text(m.title) }), key: m.key, icon: iconOf(item) });
  }
  for (const g of snapshot.graphs) {
    if (!layout.graphs[g.key]?.height) continue;
    entries.push({ kind: 'graph', label: tr.graph(g), meta: tr.t('graph_only'), graph: g.key, icon: graphIcon(g) });
  }
  for (const st of snapshot.stages) {
    entries.push({ kind: 'stage', label: stageHeading(tr.t('stage', { n: st.number }), st.number, tr.text(st.name)), meta: '', stage: st.number, icon: null });
  }

  const palette = html('div', 'arf-pg__palette', root);
  palette.hidden = true;
  palette.setAttribute('role', 'dialog');
  palette.setAttribute('aria-modal', 'true');
  palette.setAttribute('aria-label', tr.t('search_button'));
  const paletteBox = html('div', 'arf-pg__palette-box', palette);
  const paletteField = html('label', 'arf-pg__palette-field', paletteBox);
  paletteField.append(iconSvg(ICONS.search));
  const paletteInput = html('input', '', paletteField);
  paletteInput.type = 'text';
  paletteInput.placeholder = tr.t('palette_placeholder');
  paletteInput.setAttribute('aria-label', tr.t('palette_placeholder'));
  paletteInput.setAttribute('role', 'combobox');
  paletteInput.setAttribute('aria-expanded', 'true');
  paletteInput.autocomplete = 'off';
  paletteInput.spellcheck = false;
  const results = html('ul', 'arf-pg__results', paletteBox);
  results.id = `${markerPrefix}-results`;
  results.setAttribute('role', 'listbox');
  paletteInput.setAttribute('aria-controls', results.id);
  html('p', 'arf-pg__palette-keys', paletteBox, tr.t('palette_keys'));
  let shown: Entry[] = [];
  let cursor = 0;

  function defaultEntries(): Entry[] {
    const available = snapshot.milestones.filter((m) => states.get(m.key) === 'available').map((m) => m.key);
    const pick = new Set(available.slice(0, 6));
    return [...entries.filter((e) => e.kind === 'milestone' && pick.has(e.key)), ...entries.filter((e) => e.kind === 'graph').slice(0, 8)];
  }

  function renderResults() {
    const q = paletteInput.value.trim();
    // Milestones first on equal footing: they are what the graph is made of.
    const boost: Record<Entry['kind'], number> = { milestone: 12, graph: 8, stage: 4, item: 0 };
    shown = q
      ? rank(q, entries, (e) => e.label, entries.length)
          // A mod's goals often start with its name: the mod itself comes first when its whole name is typed.
          .map((r) => ({ ...r, score: r.score + boost[r.entry.kind] + (r.entry.kind === 'graph' && fold(r.entry.label) === fold(q) ? 100 : 0) }))
          .sort((a, b) => b.score - a.score)
          .slice(0, 14)
          .map((r) => r.entry)
      : defaultEntries();
    cursor = Math.min(cursor, Math.max(0, shown.length - 1));
    results.replaceChildren();
    if (shown.length === 0) {
      html('li', 'arf-pg__results-empty', results, tr.t('palette_empty'));
      paletteInput.removeAttribute('aria-activedescendant');
      return;
    }
    shown.forEach((entry, i) => {
      const li = html('li', `arf-pg__result${i === cursor ? ' is-cursor' : ''}`, results);
      li.id = `${markerPrefix}-r${i}`;
      li.setAttribute('role', 'option');
      li.setAttribute('aria-selected', String(i === cursor));
      const icon = html('span', 'arf-pg__result-icon', li);
      if (entry.icon) {
        const img = html('img', '', icon);
        img.src = entry.icon;
        img.alt = '';
        onMissing(img, () => document.createTextNode(entry.label.slice(0, 2).toUpperCase()));
      } else icon.textContent = entry.kind === 'stage' ? String(entry.stage) : entry.label.slice(0, 2).toUpperCase();
      const text = html('span', 'arf-pg__result-text', li);
      html('b', '', text, entry.label);
      if (entry.meta) html('small', '', text, entry.meta);
      html('span', `arf-pg__result-kind is-${entry.kind}`, li, tr.t(`kind_${entry.kind}`));
      li.addEventListener('pointermove', () => {
        if (cursor === i) return;
        cursor = i;
        syncCursor();
      });
      li.addEventListener('click', () => run(entry));
    });
    syncCursor();
  }

  function syncCursor() {
    results.querySelectorAll('.arf-pg__result').forEach((li, i) => {
      li.classList.toggle('is-cursor', i === cursor);
      li.setAttribute('aria-selected', String(i === cursor));
      if (i === cursor) li.scrollIntoView({ block: 'nearest' });
    });
    paletteInput.setAttribute('aria-activedescendant', `${markerPrefix}-r${cursor}`);
  }

  function run(entry: Entry) {
    closePalette();
    if (entry.kind === 'milestone' || entry.kind === 'item') focus(entry.key);
    else if (entry.kind === 'graph') {
      activeTag = null;
      showOnly([entry.graph]);
      applyFilter(true);
      // Not back to the button that opened the search: Escape there would be the host page's.
      canvas.focus({ preventScroll: true });
    } else flyToStage(entry.stage);
  }

  let returnFocus: Element | null = null;
  function openPalette() {
    returnFocus = document.activeElement;
    palette.hidden = false;
    paletteInput.value = '';
    cursor = 0;
    renderResults();
    paletteInput.focus();
  }
  function closePalette() {
    if (palette.hidden) return;
    palette.hidden = true;
    // Escape must still reach the filter: from a button of the host page it would not.
    if (isFiltered() && !root.contains(returnFocus)) canvas.focus({ preventScroll: true });
    else if (returnFocus instanceof HTMLElement || returnFocus instanceof SVGElement) returnFocus.focus({ preventScroll: true });
  }

  paletteInput.addEventListener('input', () => {
    cursor = 0;
    renderResults();
  });
  paletteInput.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      if (shown.length === 0) return;
      cursor = (cursor + (e.key === 'ArrowDown' ? 1 : shown.length - 1)) % shown.length;
      syncCursor();
    } else if (e.key === 'Enter') {
      e.preventDefault();
      if (shown[cursor]) run(shown[cursor]);
    } else if (e.key === 'Escape') {
      e.preventDefault();
      closePalette();
    } else if (e.key === 'Tab') e.preventDefault();
  });
  palette.addEventListener('pointerdown', (e) => {
    if (e.target === palette) closePalette();
  });

  // ---- theme ----
  function syncThemeButton() {
    const dark = root.dataset.theme === 'dark';
    const label = dark ? tr.t('theme_light') : tr.t('theme_dark');
    themeButton.title = label;
    themeButton.setAttribute('aria-label', label);
    themeButton.replaceChildren(iconSvg(dark ? ICONS.sun : ICONS.moon));
  }
  function applyTheme(theme: 'dark' | 'light') {
    root.dataset.theme = theme;
    syncThemeButton();
  }
  function setTheme(theme: 'dark' | 'light') {
    applyTheme(theme);
    options.onThemeChange?.(theme);
  }

  let userMoved = false;
  const resize = new ResizeObserver(() => {
    if (!userMoved) frame();
    else applyView();
  });
  draw();
  syncChips();
  home();
  resize.observe(stage);
  const linked = readHash();
  if (linked && byKey.has(linked)) requestAnimationFrame(() => focus(linked, false));

  return {
    select,
    focus: (key: string) => focus(key),
    reveal,
    setTheme: applyTheme,
    openSearch: openPalette,
    fit,
    getView: () => ({ ...view }),
    setView(next: ViewTransform) {
      userMoved = true;
      flight++;
      Object.assign(view, next);
      applyView();
    },
    showGraphs(keys: string[] | null) {
      activeTag = null;
      showOnly(keys);
      applyFilter();
    },
    getFilter: currentFilter,
    setFilter(filter: GraphFilter) {
      activeTag = filter.tag;
      showOnly(filter.graphs);
      applyFilter();
    },
    destroy() {
      resize.disconnect();
      document.removeEventListener('keydown', onGlobalKey);
      document.removeEventListener('pointerdown', onOutside);
      root.remove();
    },
  };
}
