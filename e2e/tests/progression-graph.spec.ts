import { expect, test, type Page } from '@playwright/test';
import { proof } from './proof';

// Progression graph viewer (spec 018 item 3) on the committed fixture: the 31 Jul 2026 tree and a demo state.
// Screenshots are attached to the report for a visual review; the assertions check behaviour only.

async function onlyMekanism(page: Page) {
  await page.locator('.arf-pg__mods').click();
  await page.locator('.arf-pg__menu .arf-pg__chip[data-graph="mekanism"]').click();
  await page.keyboard.press('Escape');
}

test.beforeEach(async ({ page }) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
});

test('player view draws the whole tree with the stage header', async ({ page }, testInfo) => {
  await page.goto('/progression/E2E_Gold');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  await expect(page.locator('.arf-pg__node')).toHaveCount(194);
  await expect(page.locator('.arf-pg__widget').first()).toContainText('20 / 40');
  await expect(page.locator('.arf-pg__node.is-done').first()).toBeVisible();
  await testInfo.attach('player-view', { body: await page.screenshot(), contentType: 'image/png' });
});

test('clicking a milestone opens its detail panel and colours its links', async ({ page }, testInfo) => {
  await page.goto('/progression/E2E_Gold');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  await onlyMekanism(page);
  await page.locator('.arf-pg__node[data-key="mekanism/mekanism_advanced_tank"]').click();

  const panel = page.locator('.arf-pg__panel');
  await expect(panel).toBeVisible();
  await expect(panel.locator('h3')).toHaveText('Mekanism: Advanced Tank');
  await expect(page.locator('.arf-pg__edge.is-in[data-from="mekanism/mekanism_basic_tank"][data-to="mekanism/mekanism_advanced_tank"]')).toHaveCount(1);
  await expect(page.locator('.arf-pg__edge.is-out[data-from="mekanism/mekanism_advanced_tank"]')).toHaveCount(1);
  await testInfo.attach('selected', { body: await page.screenshot(), contentType: 'image/png' });
});

test('the first mod picked shows only that mod, a second adds its rows, and none left shows every mod', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  const mod = (key: string) => page.locator(`.arf-pg__menu .arf-pg__chip[data-graph="${key}"]`);
  const others = page.locator('.arf-pg__node:not([data-key^="mekanism/"])');
  const second = await page.locator('.arf-pg__menu .arf-pg__chip:not([data-graph="mekanism"])').first().getAttribute('data-graph');
  await page.locator('.arf-pg__mods').click();
  await expect(page.locator('.arf-pg__menu .arf-pg__chip.is-on')).toHaveCount(0);

  await mod('mekanism').click();
  await expect(others).toHaveCount(0);
  await expect(mod('mekanism')).toHaveAttribute('aria-pressed', 'true');

  await mod(second!).click();
  await expect(page.locator(`.arf-pg__node[data-key^="${second}/"]`)).not.toHaveCount(0);
  await expect(page.locator('.arf-pg__menu .arf-pg__chip.is-on')).toHaveCount(2);

  await mod('mekanism').click();
  await mod(second!).click();
  await expect(page.locator('.arf-pg__node')).toHaveCount(194);
});

test('a chosen filter reads at a glance from one that is not', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await onlyMekanism(page);
  const background = (selector: string) => page.locator(selector).evaluate((el) => getComputedStyle(el).backgroundImage);

  expect(await background('.arf-pg__mods')).toContain('gradient');
  expect(await background('.arf-pg__tagbar .arf-pg__chip:first-child')).toBe('none');
});

for (const [width, height, share] of [[1280, 720, 0.14], [400, 800, 0.2], [390, 800, 0.2], [360, 800, 0.2]]) {
  test(`the bars above the graph stay under ${Math.round(share * 100)} % of a ${width} x ${height} window`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await page.goto('/progression/E2E_Gold');
    await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

    const graph = (await page.locator('.arf-pg').boundingBox())!;
    const map = (await page.locator('.arf-pg__stage').boundingBox())!;

    expect((map.y - graph.y) / height).toBeLessThan(share);
  });
}

// The fixture tree has no tag: give its mods enough of them to overflow a phone.
async function withTags(page: Page) {
  await page.route('**/progression-fixture/model.json*', async (route) => {
    const response = await route.fetch();
    const model = (await response.json()) as { graphs: { tags?: string[] }[] };
    const tags = ['tech', 'magic', 'farming', 'storage', 'power', 'automation'];
    model.graphs.forEach((g, i) => (g.tags = [tags[i % tags.length]]));
    await route.fulfill({ response, json: model });
  });
}

// The demo player at another stage, optionally with other deliveries to make.
async function playerAt(page: Page, stage: number, module?: { item: string; count: number }[]) {
  await page.route('**/progression-fixture/state-demo.json', async (route) => {
    const response = await route.fetch();
    const deliveries = [{ item: 'minecraft:iron_ingot', delivered: 274_950 }, { item: 'minecraft:redstone', delivered: 118_400 }, { item: 'minecraft:copper_ingot', delivered: 9_950 }];
    await route.fulfill({ response, json: { ...(await response.json()), open_stage: stage, deliveries } });
  });
  if (!module) return;
  await page.route('**/progression-fixture/model.json*', async (route) => {
    const response = await route.fetch();
    const model = (await response.json()) as { stages: { number: number; module: unknown }[] };
    for (const s of model.stages) if (s.number === stage) s.module = module;
    await route.fulfill({ response, json: model });
  });
}

for (const width of [360, 390, 400]) {
  test(`the three deliveries share one row, uncut, on a ${width} px phone`, async ({ page }) => {
    await page.setViewportSize({ width, height: 800 });
    await playerAt(page, 10, [{ item: 'minecraft:iron_ingot', count: 275_000 }, { item: 'minecraft:redstone', count: 132_000 }, { item: 'minecraft:copper_ingot', count: 188_000 }]);
    await page.goto('/progression/E2E_Gold');
    await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

    const rows = await page.locator('.arf-pg__delivery').evaluateAll((els) => els.map((el) => {
      const count = el.querySelector('.arf-pg__count')!;
      return { top: el.getBoundingClientRect().top, right: el.getBoundingClientRect().right, cut: count.scrollWidth > count.clientWidth };
    }));

    expect(rows).toHaveLength(3);
    expect(new Set(rows.map((r) => r.top)).size).toBe(1);
    expect(Math.max(...rows.map((r) => r.right))).toBeLessThanOrEqual(width);
    expect(rows.filter((r) => r.cut)).toEqual([]);
  });
}

test('the last stage keeps its delivery counters without announcing a next stage', async ({ page }) => {
  await playerAt(page, 11);
  await page.goto('/progression/E2E_Gold');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  await expect(page.locator('.arf-pg__delivery')).toHaveCount(3);
  await expect(page.locator('.arf-pg__widget--module h2')).toHaveText('Module');
  expect(await page.locator('.arf-pg__top').evaluate((el) => el.outerHTML)).not.toMatch(/stage 12/i);
});

for (const width of [1440, 1280, 800, 360]) {
  test(`a visible label says what the counters are at ${width} px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 800 });
    await page.goto('/progression/E2E_Gold');
    await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

    await expect(page.locator('.arf-pg__widget--module h2').getByText('Module', { exact: true })).toBeVisible();
  });
}

for (const locale of ['en', 'fr']) {
  for (const width of [1001, 1032, 1240]) {
    for (const single of [false, true]) {
      test(`the ${locale} hint stays clear of ${single ? 'one long-named delivery' : 'three deliveries'} at ${width} px`, async ({ page }) => {
        await page.setViewportSize({ width, height: 800 });
        await playerAt(page, 2, single ? [{ item: 'mekanism:ultimate_control_circuit_with_a_very_long_name', count: 250_000 }] : undefined);
        await page.goto(`/progression/E2E_Gold?locale=${locale}`);
        await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

        const right = (selector: string) => page.locator(selector).evaluate((el) => el.getBoundingClientRect().right);
        const module = (await page.locator('.arf-pg__widget--module').boundingBox())!;

        expect(await right('.arf-pg__widget--stage .arf-pg__hint')).toBeLessThanOrEqual(module.x);
        expect((await page.locator('.arf-pg__widget--stage .arf-pg__hint').boundingBox())!.width).toBeGreaterThan(60);
      });
    }
  }
}

test('the wheel moves the tag line sideways but leaves a zoom and a sideways swipe to the browser', async ({ page }) => {
  await page.setViewportSize({ width: 400, height: 800 });
  await withTags(page);
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  // True when the browser is left to handle the turn.
  const turn = (init: WheelEventInit) => page.locator('.arf-pg__tagbar').evaluate((el, i) => el.dispatchEvent(new WheelEvent('wheel', { ...i, bubbles: true, cancelable: true })), init);

  expect(await turn({ deltaY: 60, ctrlKey: true })).toBe(true);
  expect(await turn({ deltaX: 60, deltaY: 10 })).toBe(true);
  expect(await turn({ deltaX: 5, deltaY: 60 })).toBe(false);
});

test('the mods list closes when the focus leaves it', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await page.locator('.arf-pg__mods').click();
  await page.keyboard.press('Tab');
  await expect(page.locator('.arf-pg__menu .arf-pg__chip').first()).toBeFocused();
  await expect(page.locator('.arf-pg__menu')).toBeVisible();

  await page.locator('.arf-pg__menu .arf-pg__chip').last().focus();
  await page.keyboard.press('Tab');

  await expect(page.locator('.arf-pg__menu')).toBeHidden();
});

test('the mods button says what it does and gives the whole name of the mod shown', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  const button = page.locator('.arf-pg__mods');
  await expect(button).toHaveAttribute('aria-label', /^Filter by mod, Mods \d+$/);

  await onlyMekanism(page);

  await expect(button).toHaveAttribute('aria-label', /^Filter by mod, Mekanism 1 \/ \d+$/);
  await expect(button).toHaveAttribute('title', 'Mekanism');
});

test('picking every mod one by one is the same as no filter, even with a mod that has no milestone', async ({ page }) => {
  await page.route('**/progression-fixture/model.json*', async (route) => {
    const response = await route.fetch();
    const model = (await response.json()) as { graphs: { key: string }[]; milestones: { graph: string }[] };
    const keep = ['mekanism', 'create'];
    model.graphs = [...model.graphs.filter((g) => keep.includes(g.key)), { ...model.graphs[0], key: 'empty_mod' }];
    model.milestones = model.milestones.filter((m) => keep.includes(m.graph));
    await route.fulfill({ response, json: model });
  });
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await page.locator('.arf-pg__mods').click();
  await expect(page.locator('.arf-pg__menu .arf-pg__chip')).toHaveCount(2);

  for (const chip of await page.locator('.arf-pg__menu .arf-pg__chip').all()) await chip.click();

  await expect(page.locator('.arf-pg__tagbar .arf-pg__chip').first()).toHaveAttribute('aria-pressed', 'true');
  await expect(page.locator('.arf-pg__mods')).not.toHaveClass(/is-on/);
});

test('arrow keys in the mods list leave the graph alone', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await onlyMekanism(page);
  await page.locator('.arf-pg__node[data-key="mekanism/mekanism_advanced_tank"]').click();
  await expect(page.locator('.arf-pg__panel h3')).toHaveText('Mekanism: Advanced Tank');
  await page.locator('.arf-pg__mods').click();
  await page.keyboard.press('Tab');

  await page.keyboard.press('ArrowLeft');

  await expect(page.locator('.arf-pg__panel h3')).toHaveText('Mekanism: Advanced Tank');
  await expect(page.locator('.arf-pg__menu')).toBeVisible();
});

test('Ctrl+K opens the search palette and Enter opens the best milestone', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  await page.keyboard.press('Control+k');
  await page.keyboard.type('digital miner');
  await page.keyboard.press('Enter');

  await expect(page.locator('.arf-pg__panel h3')).toHaveText('Mekanism: Do the mining for me !');
});

test('the palette ranks a milestone above the items it unlocks', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  await page.locator('[data-progression-search]').click();
  await page.keyboard.type('adv tank');

  await expect(page.locator('.arf-pg__result').first()).toContainText('Mekanism: Advanced Tank');
});

test('hovering a milestone highlights where it comes from and where it leads', async ({ page }) => {
  await page.goto('/progression/E2E_Gold');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await onlyMekanism(page);

  await page.locator('.arf-pg__node[data-key="mekanism/mekanism_advanced_tank"]').hover();

  await expect(page.locator('.arf-pg__node.is-upstream[data-key="mekanism/mekanism_basic_tank"]')).toHaveCount(1);
  await expect(page.locator('.arf-pg__node.is-downstream[data-key="mekanism/mekanism_elite_tank"]')).toHaveCount(1);
});

test('a later-stage requirement shows as a badge and its link only on hover', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await expect(page.locator('.arf-pg__edge--back')).toHaveCount(0);
  // The home view starts on the first rows: the milestone with the badge may be further down.
  await page.locator('.arf-pg__tool[aria-label="Fit to screen"]').click();

  await page.locator('.arf-pg__node:has(.arf-pg__warn)').first().hover();

  await expect(page.locator('.arf-pg__edge--back').first()).toBeVisible();
});

test('the selected milestone is kept in the URL and reopened from it', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await onlyMekanism(page);
  await page.locator('.arf-pg__node[data-key="mekanism/mekanism_advanced_tank"]').click();
  await expect(page).toHaveURL(/#m=mekanism%2Fmekanism_advanced_tank$/);

  await page.reload();

  await expect(page.locator('.arf-pg__panel h3')).toHaveText('Mekanism: Advanced Tank');
});

test('the graph follows the site theme and its switch drives the site', async ({ browser }) => {
  const context = await browser.newContext({ colorScheme: 'light' });
  const page = await context.newPage();
  await page.goto('/progression');
  const root = page.locator('.arf-pg');
  await expect(root).toHaveAttribute('data-theme', 'light');

  await page.locator('.arf-pg__tool--theme').click();

  await expect(root).toHaveAttribute('data-theme', 'dark');
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
  await context.close();
});

test('player page lists the next milestones and the owner switches it to private', async ({ page }, testInfo) => {
  await page.goto('/_e2e/login/E2E_Gold');
  await page.goto('/progression/E2E_Gold');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  const next = page.locator('[data-progression-side] [data-next] li button');
  await expect(next.first()).toBeVisible();
  await next.first().click();
  await expect(page.locator('.arf-pg__panel')).toBeVisible();
  const privacy = page.locator('[data-privacy-switch]');
  await expect(privacy).toBeChecked();
  await testInfo.attach('player-progress-page', { body: await page.screenshot(), contentType: 'image/png' });

  const saved = page.waitForResponse((r) => r.url().includes('/visibility') && r.request().method() === 'PUT');
  await privacy.uncheck();

  expect((await saved).status()).toBe(200);
  await page.reload();
  await expect(page.locator('[data-privacy-switch]')).not.toBeChecked();

  const restored = page.waitForResponse((r) => r.url().includes('/visibility'));
  await page.locator('[data-privacy-switch]').check();
  expect((await restored).status()).toBe(200);
});

test('on a phone, an open goal is not covered and stays inside the screen', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/_e2e/login/E2E_Gold');
  await page.goto('/progression/E2E_Gold');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  const next = page.locator('[data-progression-side] [data-next]');
  if (!(await next.evaluate((box: HTMLDetailsElement) => box.open))) await next.locator('summary').click();

  await next.locator('li button').first().click();

  const panel = page.locator('.arf-pg__panel');
  await expect(panel).toBeVisible();
  await expect(page.locator('[data-progression-side]')).toBeHidden();
  const box = (await panel.boundingBox())!;
  expect(box.x).toBeGreaterThanOrEqual(0);
  expect(box.x + box.width).toBeLessThanOrEqual(390);
  await panel.locator('.arf-pg__close').click();
  await expect(page.locator('[data-progression-side]')).toBeVisible();
});

test('a visitor sees no privacy switch on another player page', async ({ page }) => {
  await page.goto('/progression/E2E_Silver');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  await expect(page.locator('[data-privacy-switch]')).toHaveCount(0);
});

test('the player page rings the targeted milestone and centres on it', async ({ page }) => {
  await page.route('**/progression-fixture/state-demo.json', async (route) => {
    const response = await route.fetch();
    await route.fulfill({ response, json: { ...(await response.json()), target: 'mekanism/mekanism_advanced_tank' } });
  });
  await page.goto('/progression/E2E_Gold');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await expect(page.locator('.arf-pg__node[data-key="mekanism/mekanism_advanced_tank"]')).toHaveClass(/is-mark-target/);

  await page.locator('.arf-pg__tool--target').click();

  await expect(page.locator('.arf-pg__panel h3')).toHaveText('Mekanism: Advanced Tank');
});

test('the player page has no centre tool when nothing is targeted', async ({ page }) => {
  await page.goto('/progression/E2E_Gold');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  await expect(page.locator('.arf-pg__tool--target')).toHaveCount(0);
});

// Staging, 29 Nov 2026: the fixture's icon index pointed at display-name files that were never committed,
// so every node fell back to its initials. Every icon the graph asks for must load.
test('every icon the graph requests loads and every node with an item shows it', async ({ page }, testInfo) => {
  const icons = new Map<string, number>();
  page.on('response', (response) => {
    if (/\/icons\/|item_textures/.test(response.url())) icons.set(response.url(), response.status());
  });
  page.on('requestfailed', (request) => {
    if (/\/icons\/|item_textures/.test(request.url())) icons.set(request.url(), 0);
  });

  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await page.waitForLoadState('networkidle');

  const broken = [...icons].filter(([, status]) => status !== 200);
  expect(icons.size).toBeGreaterThan(150);
  expect(broken).toEqual([]);
  const withoutImage = await page.locator('.arf-pg__node').evaluateAll((nodes) =>
    nodes.filter((n) => !n.querySelector('image.arf-pg__icon')).map((n) => (n as HTMLElement).dataset.key),
  );
  // These eight fixture milestones have no unlock and nothing to deliver: no item to draw, initials by design.
  expect(withoutImage).toHaveLength(8);
  const loaded = await page.locator('image.arf-pg__icon').count();
  expect(loaded).toBe(186);
  await proof(page, testInfo, '04-icons-after-local-fixture-1920');
});

async function onlyCreateFromSearch(page: Page) {
  await page.keyboard.press('Control+k');
  await page.keyboard.type('create');
  await page.locator('.arf-pg__result:has(.is-graph)').first().click();
}

test('a mod chosen in the search names the filter and its button brings every mod back', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await expect(page.locator('.arf-pg__filter')).toBeHidden();

  await onlyCreateFromSearch(page);

  await expect(page.locator('.arf-pg__filter')).toContainText('Showing only');
  await expect(page.locator('.arf-pg__filter b')).toHaveText('Create');
  await page.locator('.arf-pg__filter-clear').click();
  await expect(page.locator('.arf-pg__filter')).toBeHidden();
  await expect(page.locator('.arf-pg__node')).toHaveCount(194);
});

test('Escape brings every mod back after a search', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await onlyCreateFromSearch(page);
  await expect(page.locator('.arf-pg__filter')).toBeVisible();

  await page.keyboard.press('Escape');

  await expect(page.locator('.arf-pg__node')).toHaveCount(194);
});

test('Escape closes an open goal before it removes the filter', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await onlyMekanism(page);
  await page.locator('.arf-pg__node[data-key="mekanism/mekanism_advanced_tank"]').click();

  await page.keyboard.press('Escape');

  await expect(page.locator('.arf-pg__panel')).toBeHidden();
  await expect(page.locator('.arf-pg__filter b')).toHaveText('Mekanism');
  await page.keyboard.press('Escape');
  await expect(page.locator('.arf-pg__filter')).toBeHidden();
});

interface NameOnScreen { graph: string; left: number; right: number; top: number; bottom: number; tileLeft: number; tileTop: number; tileSize: number }

/** Each mod name with the tile of its row's first goal, as drawn on screen. */
const shownNames = (page: Page): Promise<NameOnScreen[]> => page.evaluate(() => {
  const tiles = [...document.querySelectorAll<SVGGElement>('.arf-pg__node')].map((n) => ({ graph: n.dataset.key!.split('/')[0], box: n.querySelector('.arf-pg__tile')!.getBoundingClientRect() }));
  return [...document.querySelectorAll<SVGTextElement>('.arf-pg__name')].map((el) => {
    const r = el.getBoundingClientRect();
    const first = tiles.filter((t) => t.graph === el.dataset.graph).reduce((a, b) => (b.box.left < a.box.left ? b : a)).box;
    return { graph: el.dataset.graph!, left: r.left, right: r.right, top: r.top, bottom: r.bottom, tileLeft: first.left, tileTop: first.top, tileSize: first.width };
  });
});

const zoomOf = (page: Page) => page.locator('.arf-pg__world').evaluate((el) => (el as SVGGElement).transform.baseVal.consolidate()!.matrix.a);

async function dragMap(page: Page, dx: number, dy: number) {
  const box = (await page.locator('.arf-pg__canvas').boundingBox())!;
  const x = box.x + box.width / 2, y = box.y + box.height / 2;
  await page.mouse.move(x, y);
  await page.mouse.down();
  await page.mouse.move(x + dx, y + dy, { steps: 4 });
  await page.mouse.up();
}

test('a mod name keeps its place and size beside its first goal through pans and zooms', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  const inMapUnits = async () => {
    const k = await zoomOf(page);
    return (await shownNames(page)).map((n) => [(n.tileLeft - n.right) / k, (n.tileTop - n.top) / k, (n.bottom - n.top) / k, n.tileSize / k]);
  };
  const before = await inMapUnits();
  const zooms = new Set([await zoomOf(page)]);

  for (const [dx, dy, wheel] of [[-300, 0, 0], [120, -250, 400], [-80, 60, 500], [200, 90, -1300]]) {
    await dragMap(page, dx, dy);
    if (wheel) await page.mouse.wheel(0, wheel);
    zooms.add(await zoomOf(page));
    const after = await inMapUnits();
    after.forEach((row, i) => row.forEach((value, j) => expect(Math.abs(value - before[i][j])).toBeLessThan(1.5)));
  }

  expect(zooms.size).toBe(4);
});

test('panned to the right, a mod name leaves the screen just before its first goal', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  const canvas = (await page.locator('.arf-pg__canvas').boundingBox())!;
  const [start] = await shownNames(page);
  expect(start.left).toBeGreaterThanOrEqual(canvas.x);

  await dragMap(page, -(start.right + 10 - canvas.x), 0);
  const [nameGone] = await shownNames(page);
  await dragMap(page, -(nameGone.tileLeft + nameGone.tileSize + 10 - canvas.x), 0);
  const [bothGone] = await shownNames(page);

  expect(nameGone.right).toBeLessThan(canvas.x);
  expect(nameGone.tileLeft).toBeGreaterThan(canvas.x);
  expect(bothGone.tileLeft + bothGone.tileSize).toBeLessThan(canvas.x);
  expect(bothGone.right).toBeLessThan(nameGone.right);
});

for (const [width, height] of [[1600, 1000], [854, 480], [390, 844]]) {
  test(`the page opens with the first mod name whole, and fit cuts none at the sides, on a ${width} x ${height} screen`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await page.goto('/progression');
    await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
    const canvas = (await page.locator('.arf-pg__canvas').boundingBox())!;
    const inside = (n: NameOnScreen) => n.left >= canvas.x && n.right <= canvas.x + canvas.width && n.top >= canvas.y && n.bottom <= canvas.y + canvas.height;

    const [first] = await shownNames(page);
    await page.locator('.arf-pg__tool[aria-label="Fit to screen"]').click();
    const fitted = await shownNames(page);

    expect(inside(first)).toBe(true);
    expect(fitted).toHaveLength(12);
    // The smallest zoom is still too tall for twelve rows in a 480 px window: there, only the width is fitted.
    const cut = fitted.filter((n) => (height === 480 ? n.left < canvas.x || n.right > canvas.x + canvas.width : !inside(n)));
    expect(cut).toEqual([]);
  });
}

test('a player at a later stage opens on the mod names and that stage together', async ({ page }) => {
  await page.goto('/progression/E2E_Gold');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  const canvas = (await page.locator('.arf-pg__canvas').boundingBox())!;

  const names = await shownNames(page);
  const stage = (await page.locator('.arf-pg__col.is-current').boundingBox())!;

  expect(Math.min(...names.map((n) => n.left))).toBeGreaterThanOrEqual(canvas.x);
  expect(stage.x + 100).toBeLessThan(canvas.x + canvas.width);
});

test('a first stage wider than a phone still opens on the whole mod name', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.route('**/model.json*', async (route) => {
    const response = await route.fetch();
    const model = await response.json();
    model.layout.columns[0].width += 840;
    for (const c of model.layout.columns.slice(1)) c.x += 840;
    await route.fulfill({ response, json: model });
  });
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  const [first] = await shownNames(page);

  expect(first.left).toBeGreaterThanOrEqual(0);
  expect(first.tileLeft + first.tileSize).toBeLessThan(390);
});

test('no mod name covers a goal, its caption, a link or another name, even a long name of a mod that starts late', async ({ page }) => {
  await page.route('**/model.json*', async (route) => {
    const response = await route.fetch();
    const model = await response.json();
    for (const g of model.graphs) if (g.key === 'enderio') g.name = { en: 'Applied Energistics 2 Extended' };
    // This mod now starts at the fourth stage: its name sits over the columns before it.
    const shift = model.layout.columns[3].x;
    const lane = model.layout.graphs.enderio;
    for (const p of Object.values(lane.nodes) as { x: number }[]) p.x += shift;
    for (const e of lane.edges) for (const p of [...e.points, ...(e.junctions ?? [])]) p.x += shift;
    await route.fulfill({ response, json: model });
  });
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  const covered = await page.evaluate(() => {
    const names = [...document.querySelectorAll<SVGTextElement>('.arf-pg__name')];
    const hits: string[] = [];
    for (const name of names) {
      const n = name.getBoundingClientRect();
      const others = [...document.querySelectorAll('.arf-pg__tile, .arf-pg__caption, .arf-pg__name')].filter((el) => el !== name);
      for (const el of others) {
        const r = el.getBoundingClientRect();
        if (r.left < n.right && r.right > n.left && r.top < n.bottom && r.bottom > n.top) hits.push(`${name.dataset.graph} on ${el.getAttribute('class')}`);
      }
      const box = name.getBBox();
      for (const edge of document.querySelectorAll<SVGPathElement>('.arf-pg__edge')) {
        for (let at = 0; at <= edge.getTotalLength(); at += 6) {
          const p = edge.getPointAtLength(at);
          if (p.x > box.x && p.x < box.x + box.width && p.y > box.y && p.y < box.y + box.height) {
            hits.push(`${name.dataset.graph} on a link of ${edge.dataset.from}`);
            break;
          }
        }
      }
    }
    return hits;
  });

  const late = (await shownNames(page)).find((n) => n.graph === 'enderio')!;
  const secondStage = await page.locator('.arf-pg__col').nth(1).boundingBox();
  expect(covered).toEqual([]);
  expect(late.left).toBeGreaterThan(secondStage!.x);
  await expect(page.locator('.arf-pg__name[data-graph="enderio"]')).toHaveText(/^Applied.*Extended$/);
});

test('the fitted view stays after the window is resized or a font arrives late', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await page.locator('.arf-pg__tool[aria-label="Fit to screen"]').click();
  const fitted = await zoomOf(page);

  await page.setViewportSize({ width: 1400, height: 900 });
  await page.evaluate(() => document.fonts.dispatchEvent(new Event('loadingdone')));
  await page.waitForTimeout(200);

  expect(await zoomOf(page)).toBeCloseTo(fitted, 5);
});

test('a shared link stays on its goal when a font arrives late', async ({ page }) => {
  const key = 'mekanism/mekanism_advanced_tank';
  await page.goto(`/progression#m=${encodeURIComponent(key)}`);
  await expect(page.locator('.arf-pg__panel')).toBeVisible();
  const place = () => page.locator('.arf-pg__world').getAttribute('transform');
  const linked = await place();

  await page.evaluate(() => document.fonts.dispatchEvent(new Event('loadingdone')));
  await page.setViewportSize({ width: 1500, height: 950 });
  await page.waitForTimeout(200);

  expect(await place()).toBe(linked);
  const tile = (await page.locator(`.arf-pg__node[data-key="${key}"] .arf-pg__tile`).boundingBox())!;
  const canvas = (await page.locator('.arf-pg__canvas').boundingBox())!;
  expect(tile.y).toBeGreaterThan(canvas.y);
  expect(tile.y + tile.height).toBeLessThan(canvas.y + canvas.height);
});

test('a tree without any stage opens empty', async ({ page }) => {
  await page.route('**/model.json*', async (route) => {
    const response = await route.fetch();
    const model = await response.json();
    await route.fulfill({ response, json: { ...model, stages: [], graphs: [], milestones: [], layout: { ...model.layout, columns: [], graphs: {} } } });
  });

  await page.goto('/progression');

  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await expect(page.locator('.arf-pg__world')).toHaveAttribute('transform', /^translate\([-\d.]+ [-\d.]+\) scale\([\d.]+\)$/);
});

test('typing the whole name of a mod offers the mod before its goals', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  await page.keyboard.press('Control+k');
  await page.keyboard.type('mekanism');

  await expect(page.locator('.arf-pg__result').first().locator('.is-graph')).toHaveCount(1);
});

test('Escape removes a filter chosen from the search button of the site header', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await page.locator('[data-progression-search]').click();
  await page.keyboard.type('mekanism');
  await page.keyboard.press('Enter');
  await expect(page.locator('.arf-pg__filter')).toBeVisible();

  await page.keyboard.press('Escape');

  await expect(page.locator('.arf-pg__filter')).toBeHidden();
});

test('Escape removes the filter after the header search was opened again and closed', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await onlyMekanism(page);
  await expect(page.locator('.arf-pg__filter')).toBeVisible();
  await page.locator('[data-progression-search]').click();
  await expect(page.locator('.arf-pg__palette')).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(page.locator('.arf-pg__palette')).toBeHidden();
  await expect(page.locator('.arf-pg__filter')).toBeVisible();

  await page.keyboard.press('Escape');

  await expect(page.locator('.arf-pg__filter')).toBeHidden();
});

test('Escape is taken from the host page only when it did something', async ({ page }) => {
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await page.evaluate(() => {
    const seen: boolean[] = ((window as unknown as { seen: boolean[] }).seen = []);
    window.addEventListener('keydown', (e) => e.key === 'Escape' && seen.push(e.defaultPrevented));
  });
  await onlyCreateFromSearch(page);

  await page.keyboard.press('Escape');
  await page.keyboard.press('Escape');

  expect(await page.evaluate(() => (window as unknown as { seen: boolean[] }).seen)).toEqual([true, false]);
});

test('opening a goal outside a tag filter adds its mod and no longer names the tag', async ({ page }) => {
  await withTags(page);
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  const tag = page.locator('.arf-pg__chip--tag').last();
  await tag.click();
  const name = await page.locator('.arf-pg__filter b').innerText();
  const shown = await page.locator('.arf-pg__name').count();
  await expect(page.locator('.arf-pg__name[data-graph="mekanism"]')).toHaveCount(0);

  await page.keyboard.press('Control+k');
  await page.keyboard.type('Mekanism: Advanced Tank');
  await page.keyboard.press('Enter');

  await expect(page.locator('.arf-pg__name')).toHaveCount(shown + 1);
  await expect(page.locator('.arf-pg__filter b')).not.toHaveText(name);
});

test('on a phone the legend covers no mod name', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/progression');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await page.locator('.arf-pg__tool[aria-label="Fit to screen"]').click();

  const legend = (await page.locator('.arf-pg__legend').boundingBox())!;

  expect(Math.max(...(await shownNames(page)).map((n) => n.bottom))).toBeLessThanOrEqual(legend.y + 1);
});
