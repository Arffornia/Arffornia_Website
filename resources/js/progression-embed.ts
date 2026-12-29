import { mountProgressionGraph } from '../../packages/progression-graph/src/index.ts';
import type { GraphFilter, GraphLayout, Locale, NodeState, PlayerState, Snapshot, ViewHandle, ViewTransform } from '../../packages/progression-graph/src/index.ts';
import { fromApi, getJson, HttpError, loadItemNames, withLayout, type ApiState } from './progression-data.ts';
import { iconResolver, type IconIndex } from './progression-icons.ts';
import { keepPageSize } from './progression-page-size.ts';
import { targetNote, type TargetRequest } from './progression-target.ts';
import { tourState, withTourGoals, type Tour } from './progression-tour.ts';

/**
 * The progression viewer in the game's embedded browser (spec 018 D2 a). The mod answers
 * `window.arfforniaQuery` (a CEF message router): `session` gives the player's read-only token,
 * `target` asks the game server to target a milestone, which checks it before the website does, `tour` says
 * whether the player is in a tutorial plot, whose own progression and quantities are then shown, and
 * `highlight` says which milestone a tutorial step points at (spec 023): the page asks when it opens and listens to
 * `arffornia:highlight` (`detail.milestone`) while it is open. That card pulses and the others dim.
 * The token never appears in a URL and is never logged.
 */

interface PageConfig {
  mode: 'fixture' | 'api';
  modelUrl: string;
  iconsUrl: string;
  itemNamesUrl?: string;
  iconBase: string;
  stateUrl: string;
  locale: Locale;
  messages: Record<'no_model' | 'no_session' | 'target_set' | 'target_clear' | 'target_tour' | 'target_done' | 'target_locked' | 'target_pending' | 'target_pending_next' | 'target_set_next' | 'target_refused', string>;
}

interface Session {
  token: string;
  expires_at: number;
}

interface CefQuery {
  request: string;
  persistent?: boolean;
  onSuccess: (response: string) => void;
  onFailure: (code: number, message: string) => void;
}

type Bridge = (query: CefQuery) => number;

function bridge(): Bridge | null {
  return (window as unknown as { arfforniaQuery?: Bridge }).arfforniaQuery ?? null;
}

function ask<T>(query: Bridge, request: Record<string, unknown>): Promise<T> {
  return new Promise((resolve, reject) => {
    query({
      request: JSON.stringify(request),
      onSuccess: (response) => resolve(JSON.parse(response || 'null') as T),
      onFailure: (code, message) => reject(new Error(`bridge ${String(request.type)}: ${code} ${message}`)),
    });
  });
}

function retry() {
  const root = document.getElementById('progression-root')!;
  delete root.dataset.ready;
  root.querySelector('[data-loading]')?.removeAttribute('hidden');
  root.querySelectorAll('[data-error], [data-message]').forEach((message) => message.setAttribute('hidden', ''));
  void main();
}

async function main() {
  const root = document.getElementById('progression-root');
  const config = (window as unknown as { ArfforniaProgression?: PageConfig }).ArfforniaProgression;
  if (!root || !config) return;
  const query = bridge();
  let snapshot: Snapshot & { layout: GraphLayout };
  let icon: ((item: string) => string | null) | null = null;
  let itemNames: Record<string, string> | null = null;

  async function loadIcons() {
    try {
      icon = iconResolver(await getJson<IconIndex>(config!.iconsUrl), config!.iconBase);
    } catch (error) {
      console.error(String(error));
    }
  }

  try {
    const [model, names] = await Promise.all([getJson<Snapshot>(config.modelUrl), loadItemNames(config.itemNamesUrl), loadIcons()]);
    itemNames = names;
    snapshot = await withLayout(model);
  } catch (error) {
    // The game keeps this page alive between openings, so opening the graph again is the player's retry.
    window.addEventListener('arffornia:shown', retry, { once: true });
    root.dataset.ready = 'error';
    root.querySelector('[data-loading]')?.setAttribute('hidden', '');
    const message = error instanceof HttpError && error.status === 404 ? root.querySelector('[data-message]') : root.querySelector('[data-error]');
    if (message && error instanceof HttpError && error.status === 404) message.textContent = config.messages.no_model;
    message?.removeAttribute('hidden');
    console.error(String(error));
    return;
  }

  let session: Session | null = null;
  let handle: ViewHandle | null = null;
  let view: ViewTransform | null = null;
  let filter: GraphFilter | null = null;
  let selected: string | null = null;
  let theme: 'dark' | 'light' = 'dark';
  let state: PlayerState | null = null;
  let target: string | null = null;
  let pending: TargetRequest | null = null;
  let answered: (TargetRequest & { accepted: boolean }) | null = null;
  let answeredUnseen = false;
  let highlight: string | null = null;
  let tour: Tour | null = null;
  let revealed: string | null = null;
  let loads = 0;

  async function token(renew: boolean): Promise<string | null> {
    if (!query) return null;
    if (renew || !session || session.expires_at - Date.now() / 1000 < 60) {
      session = await ask<Session>(query, { type: 'session', renew });
    }
    return session.token;
  }

  async function fetchState(): Promise<ApiState | null> {
    for (const renew of [false, true]) {
      const bearer = await token(renew);
      if (!bearer) return null;
      try {
        return await getJson<ApiState>(config!.stateUrl, { Authorization: `Bearer ${bearer}` });
      } catch (error) {
        if (error instanceof HttpError && error.status === 401 && !renew) continue;
        if (error instanceof HttpError && error.status === 404) return null;
        throw error;
      }
    }
    return null;
  }

  function targetButton(key: string, nodeState: NodeState): HTMLElement | null {
    if (!state) return null;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'embed-target';
    const m = config!.messages;
    if (pending?.key === key) {
      button.textContent = m.target_pending;
      button.disabled = true;
    } else if (nodeState === 'done') {
      button.textContent = m.target_done;
      button.disabled = true;
    } else if (key === target && tour) {
      button.textContent = m.target_tour;
      button.disabled = true;
    } else if (key === target) {
      button.textContent = m.target_clear;
      button.classList.add('is-on');
      button.addEventListener('click', () => void setTarget(key, null));
    } else if (nodeState === 'available') {
      button.textContent = m.target_set;
      button.addEventListener('click', () => void setTarget(key, key));
    } else {
      button.textContent = m.target_locked;
      button.disabled = true;
    }
    const note = targetNote(key, { pending, answered, target, inTour: tour !== null, enabled: !button.disabled });
    if (!note) return button;
    const refused = note === 'target_refused';
    const wrap = document.createElement('div');
    const line = document.createElement('p');
    line.className = refused ? 'embed-target__refused' : 'embed-target__next';
    line.setAttribute('role', refused ? 'alert' : 'status');
    line.textContent = m[note];
    wrap.append(button, line);
    return wrap;
  }

  function mount() {
    if (handle) {
      view = handle.getView();
      filter = handle.getFilter();
    }
    handle?.destroy();
    handle = mountProgressionGraph(root!, {
      snapshot: tour ? withTourGoals(snapshot, tour) : snapshot,
      state,
      locale: config!.locale,
      theme,
      icon: icon ?? (() => null),
      itemName: (item) => tour?.names?.[item] ?? itemNames?.[item] ?? null,
      deepLink: false,
      escapeHint: false,
      notice: query ? null : { text: config!.messages.no_session },
      target,
      marks: highlight ? { [highlight]: 'tutorial' } : undefined,
      panelAction: targetButton,
      onSelect: (key) => {
        selected = key;
      },
      onThemeChange: (next) => {
        theme = next;
        handle?.setTheme(next);
      },
    });
    if (filter) handle.setFilter(filter);
    if (view) handle.setView(view);
    if (selected) handle.select(selected);
    if (highlight && highlight !== revealed) handle.reveal(highlight);
    revealed = highlight;
  }

  // Not awaited by refresh: the map must show at once, the pulse follows when the game answers.
  async function pullHighlight() {
    if (!query) return;
    let next: string | null = null;
    try {
      const answer = await ask<{ milestone?: string | null } | null>(query, { type: 'highlight' });
      next = typeof answer?.milestone === 'string' && answer.milestone !== '' ? answer.milestone : null;
    } catch (error) {
      console.error(String(error));
    }
    if (next !== highlight) {
      highlight = next;
      mount();
    }
  }

  async function askTour(): Promise<Tour | null> {
    if (!query) return null;
    try {
      return (await ask<{ tour?: Tour | null } | null>(query, { type: 'tour' }))?.tour ?? null;
    } catch {
      // A mod from before this request: it refuses unknown ones, and the team's progress is shown as it was then.
      return null;
    }
  }

  async function refresh() {
    const load = ++loads;
    try {
      const played = await askTour();
      if (load !== loads) return;
      if (played) {
        tour = played;
        state = tourState(played, snapshot);
        target = played.target;
      } else {
        // Before the read: when it fails, the plot's progress must not stay on screen as the team's.
        if (tour) {
          tour = null;
          state = null;
          target = null;
        }
        const raw = await fetchState();
        if (load !== loads) return;
        state = raw ? fromApi(raw) : null;
        target = raw?.target ?? null;
      }
    } catch (error) {
      console.error(String(error));
    }
    mount();
    root!.dataset.ready = 'true';
    void pullHighlight();
  }

  async function setTarget(key: string, milestone: string | null) {
    if (!query || pending) return;
    const request = { key, milestone };
    pending = request;
    answered = null;
    mount();
    try {
      await ask(query, { type: 'target', milestone });
      answered = { ...request, accepted: true };
      if (!tour) target = milestone;
    } catch (error) {
      answered = { ...request, accepted: false };
      console.error(String(error));
    }
    pending = null;
    answeredUnseen = !document.hasFocus();
    await refresh();
  }

  // Not awaited: a slow icon list must not hold back the player's progress.
  async function retryIcons() {
    await loadIcons();
    if (icon && handle) mount();
  }

  async function retryItemNames() {
    const names = await loadItemNames(config!.itemNamesUrl);
    if (!names) return;
    itemNames = names;
    if (handle) mount();
  }

  window.addEventListener('arffornia:shown', () => {
    // The game takes the focus from a closed graph: an answer that came then still has to be read.
    if (!answeredUnseen) answered = null;
    answeredUnseen = false;
    if (!icon) void retryIcons();
    if (!itemNames) void retryItemNames();
    void refresh();
  });
  window.addEventListener('arffornia:highlight', (event) => {
    const milestone = (event as CustomEvent<{ milestone?: string | null } | undefined>).detail?.milestone;
    highlight = typeof milestone === 'string' && milestone !== '' ? milestone : null;
    mount();
  });
  await refresh();
}

keepPageSize(window);
main();
