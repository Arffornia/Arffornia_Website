import { mountProgressionGraph, nodeStates } from '../../packages/progression-graph/src/index.ts';
import type { Locale, PlayerState, Snapshot, ViewHandle } from '../../packages/progression-graph/src/index.ts';
import { fromApi, getJson, HttpError, loadIconIndex, loadItemNames, withLayout, type ApiState } from './progression-data.ts';
import { iconResolver } from './progression-icons.ts';
import { bindPrivacySwitches } from './privacy-switch.ts';

interface PageConfig {
  mode: 'fixture' | 'api';
  modelUrl: string;
  stateUrl: string | null;
  iconsUrl: string;
  itemNamesUrl?: string;
  iconBase: string;
  locale: Locale;
  title: string | null;
  messages: { private: string; no_model: string; next_title: string; next_empty: string };
  notice: { text: string; action?: { label: string; href: string } } | null;
}

interface SiteTheme {
  get(): 'dark' | 'light';
  set(theme: 'dark' | 'light'): void;
}

/** The graph follows the site theme (components/themeToggle.blade.php); its own switch drives the site. */
function siteTheme(): SiteTheme | null {
  return (window as unknown as { ArfforniaTheme?: SiteTheme }).ArfforniaTheme ?? null;
}

function showMessage(root: HTMLElement, text: string) {
  root.querySelector('[data-loading]')?.setAttribute('hidden', '');
  const message = root.querySelector('[data-message]');
  if (message) {
    message.textContent = text;
    message.removeAttribute('hidden');
  }
}

async function loadState(config: PageConfig): Promise<{ state: PlayerState | null; target: string | null; hidden: boolean }> {
  if (!config.stateUrl) return { state: null, target: null, hidden: false };
  try {
    const raw = await getJson<(ApiState | PlayerState) & { target?: string | null }>(config.stateUrl);
    return { state: config.mode === 'api' ? fromApi(raw as ApiState) : (raw as PlayerState), target: raw.target ?? null, hidden: false };
  } catch (error) {
    // A private progression answers exactly like a missing one: show the tree without a player.
    if (error instanceof HttpError && error.status === 404) return { state: null, target: null, hidden: true };
    throw error;
  }
}

/** Spec 019 player view: what the player can do now, the available milestones sorted by stage. */
function showNext(snapshot: Snapshot, state: PlayerState, config: PageConfig, handle: ViewHandle) {
  const box = document.querySelector<HTMLDetailsElement>('[data-progression-side] [data-next]');
  const list = box?.querySelector('ol');
  if (!box || !list) return;
  const states = nodeStates(snapshot, state);
  const available = snapshot.milestones
    .filter((m) => states.get(m.key) === 'available')
    .map((m) => ({ key: m.key, stage: m.stage, title: (config.locale === 'fr' ? m.title.fr : undefined) ?? m.title.en }))
    .sort((a, b) => a.stage - b.stage || a.title.localeCompare(b.title));
  list.replaceChildren();
  if (available.length === 0) {
    const empty = document.createElement('li');
    empty.className = 'is-empty';
    empty.textContent = config.messages.next_empty;
    list.append(empty);
  }
  for (const milestone of available) {
    const item = document.createElement('li');
    const button = document.createElement('button');
    button.type = 'button';
    button.dataset.key = milestone.key;
    const stage = document.createElement('span');
    stage.className = 'stage';
    stage.textContent = String(milestone.stage);
    button.append(stage, document.createTextNode(milestone.title));
    button.addEventListener('click', () => handle.focus(milestone.key));
    item.append(button);
    list.append(item);
  }
  // On a phone a long open list would cover the graph.
  if (matchMedia('(max-width: 900px)').matches && available.length > 3) box.open = false;
  box.removeAttribute('hidden');
}

async function main() {
  const root = document.getElementById('progression-root');
  const config = (window as unknown as { ArfforniaProgression?: PageConfig }).ArfforniaProgression;
  if (!root || !config) return;
  bindPrivacySwitches();

  try {
    let snapshot: Snapshot;
    try {
      snapshot = await getJson<Snapshot>(config.modelUrl);
    } catch (error) {
      if (error instanceof HttpError && error.status === 404) {
        showMessage(root, config.messages.no_model);
        root.dataset.ready = 'empty';
        return;
      }
      throw error;
    }
    const [laidOut, iconIndex, player, itemNames] = await Promise.all([withLayout(snapshot), loadIconIndex(config.iconsUrl), loadState(config), loadItemNames(config.itemNamesUrl)]);
    const icon = iconResolver(iconIndex, config.iconBase);
    const handle = mountProgressionGraph(root, {
      snapshot: laidOut,
      state: player.state,
      target: player.target,
      locale: config.locale,
      title: player.hidden ? `${config.title ?? ''} · ${config.messages.private}` : (config.title ?? undefined),
      theme: siteTheme()?.get() ?? (document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light'),
      icon,
      itemName: (item) => itemNames?.[item] ?? null,
      onThemeChange: (theme) => siteTheme()?.set(theme),
      brand: false,
      searchButton: false,
      notice: config.notice,
    });
    if (player.state) showNext(laidOut, player.state, config, handle);
    const searchButton = document.querySelector<HTMLButtonElement>('[data-progression-search]');
    if (searchButton) {
      const shortcut = searchButton.querySelector('[data-shortcut]');
      if (shortcut) shortcut.textContent = /Mac|iPhone|iPad/.test(navigator.platform) ? '⌘K' : 'Ctrl K';
      searchButton.addEventListener('click', () => handle.openSearch());
    }
    window.addEventListener('arffornia:theme', (event) => handle.setTheme((event as CustomEvent<{ theme: 'dark' | 'light' }>).detail.theme));
    root.dataset.ready = 'true';
  } catch (error) {
    root.dataset.ready = 'error';
    root.querySelector('[data-loading]')?.setAttribute('hidden', '');
    root.querySelector('[data-error]')?.removeAttribute('hidden');
    console.error(error);
  }
}

main();
