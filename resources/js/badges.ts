// Badge wall and catalogue (spec 024): category chips, sort by date or rarity, and the owner's showcase pins.

for (const wall of document.querySelectorAll<HTMLElement>('[data-badge-wall]')) {
  const chips = [...wall.querySelectorAll<HTMLButtonElement>('[data-badge-filter]')];
  const cards = [...wall.querySelectorAll<HTMLElement>('[data-badge]')];
  const groups = [...wall.querySelectorAll<HTMLElement>('[data-badge-group]')];

  for (const chip of chips) {
    chip.addEventListener('click', () => {
      const wanted = chip.dataset.badgeFilter ?? '';
      for (const other of chips) other.setAttribute('aria-pressed', String(other === chip));
      for (const card of cards) card.hidden = wanted !== '' && card.dataset.category !== wanted;
      for (const group of groups) group.hidden = wanted !== '' && group.dataset.badgeGroup !== wanted;
    });
  }

  const list = wall.querySelector<HTMLElement>('[data-badge-list]');
  const sort = wall.querySelector<HTMLSelectElement>('[data-badge-sort]');
  if (list && sort) {
    const original = [...cards];
    const share = (card: HTMLElement): number => (card.dataset.share === '' ? 2 : Number(card.dataset.share));
    sort.addEventListener('change', () => {
      const earned = (card: HTMLElement): number => (card.dataset.earned === '1' ? 0 : 1);
      const sorted = [...original];
      if (sort.value === 'date') {
        sorted.sort((a, b) => earned(a) - earned(b) || (b.dataset.date ?? '').localeCompare(a.dataset.date ?? ''));
      } else if (sort.value === 'rarity') {
        // Without shares (too few players) the tier's points stand in: the harder badge first.
        sorted.sort((a, b) => earned(a) - earned(b) || share(a) - share(b) || Number(b.dataset.points) - Number(a.dataset.points));
      }
      list.append(...sorted);
    });
  }

  const status = wall.querySelector<HTMLElement>('[data-badge-pick-status]');
  const pins = [...wall.querySelectorAll<HTMLButtonElement>('[data-badge-pin]')];
  if (status && pins.length > 0) {
    const max = Number(status.dataset.max ?? 3);
    let picked = pins.filter((pin) => pin.getAttribute('aria-pressed') === 'true').map((pin) => pin.dataset.badgePin ?? '');
    const render = (): void => {
      for (const pin of pins) {
        const on = picked.includes(pin.dataset.badgePin ?? '');
        pin.setAttribute('aria-pressed', String(on));
        pin.disabled = !on && picked.length >= max;
      }
      status.textContent = picked.length === 0
        ? status.dataset.default ?? ''
        : (status.dataset.template ?? '').replace(':count', String(picked.length)).replace(':max', String(max));
    };
    render();
    // Saves run one after another with the latest picks, so two quick clicks never land out of order.
    let chain: Promise<void> = Promise.resolve();
    let saved = [...picked];
    let latest = 0;
    const save = (wanted: string[], request: number): Promise<void> => fetch(status.dataset.url ?? '', {
      method: 'PUT',
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': status.dataset.csrf ?? '' },
      body: JSON.stringify({ ids: wanted }),
    }).then(async (response) => {
      if (!response.ok) throw new Error(`PUT showcase: ${response.status}`);
      saved = ((await response.json()) as { ids: string[] }).ids;
      if (request === latest) {
        picked = saved;
        render();
      }
    }).catch((error: unknown) => {
      if (request === latest) {
        picked = saved;
        render();
        status.textContent = status.dataset.failed ?? '';
      }
      console.error(error);
    });
    for (const pin of pins) {
      pin.addEventListener('click', () => {
        const id = pin.dataset.badgePin ?? '';
        picked = picked.includes(id) ? picked.filter((other) => other !== id) : [...picked, id].slice(0, max);
        render();
        const wanted = [...picked];
        const request = ++latest;
        chain = chain.then(() => save(wanted, request));
      });
    }
  }
}
