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

for (const [width, height, share] of [[1280, 720, 0.14], [400, 800, 0.2]]) {
  test(`the bars above the graph stay under ${share * 100} % of a ${width} x ${height} window`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await page.goto('/progression/E2E_Gold');
    await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

    const graph = (await page.locator('.arf-pg').boundingBox())!;
    const map = (await page.locator('.arf-pg__stage').boundingBox())!;

    expect((map.y - graph.y) / height).toBeLessThan(share);
  });
}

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
