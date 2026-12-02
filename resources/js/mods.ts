import { matchesMod, type ModEntry } from './mods-filter.ts';

// /mods: search box and tag chips over the server-rendered cards; the state lives in the URL (?q=&tag=).
const root = document.querySelector<HTMLElement>('[data-mods]');
if (root) {
  const input = root.querySelector<HTMLInputElement>('[data-mods-search]')!;
  const chips = [...root.querySelectorAll<HTMLButtonElement>('[data-mods-tag]')];
  const cards = [...root.querySelectorAll<HTMLElement>('[data-mod]')];
  const count = root.querySelector<HTMLElement>('[data-mods-count]')!;
  const empty = root.querySelector<HTMLElement>('[data-mods-empty]')!;
  const entries = new Map<HTMLElement, ModEntry>(
    cards.map((card) => [card, { name: card.dataset.name ?? '', description: card.dataset.description ?? '', tags: (card.dataset.tags ?? '').split(' ').filter(Boolean) }]),
  );
  const params = new URLSearchParams(location.search);
  let tag: string | null = params.get('tag');
  input.value = params.get('q') ?? '';

  const apply = (): void => {
    let shown = 0;
    for (const [card, mod] of entries) {
      const visible = matchesMod(mod, input.value, tag);
      card.hidden = !visible;
      if (visible) shown++;
    }
    for (const chip of chips) chip.setAttribute('aria-pressed', String((chip.dataset.modsTag || null) === tag));
    count.textContent = (count.dataset.template ?? ':shown').replace(':shown', String(shown)).replace(':total', String(cards.length));
    empty.hidden = shown > 0;
    const url = new URL(location.href);
    url.searchParams.delete('q');
    url.searchParams.delete('tag');
    if (input.value.trim()) url.searchParams.set('q', input.value.trim());
    if (tag) url.searchParams.set('tag', tag);
    history.replaceState(null, '', url);
  };

  input.addEventListener('input', apply);
  for (const chip of chips) {
    chip.addEventListener('click', () => {
      tag = chip.dataset.modsTag || null;
      apply();
    });
  }
  if (tag !== null && !chips.some((chip) => chip.dataset.modsTag === tag)) tag = null;
  apply();
}
