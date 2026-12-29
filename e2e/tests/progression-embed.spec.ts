import { expect, test, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';

// In-game viewer page (spec 018 D2 a) on the fixture tree. The mod's CEF bridge (window.arfforniaQuery) is
// stubbed, and the token-protected state route answers the fixture's demo state in the API shape.

const demo = JSON.parse(readFileSync(new URL('../../public/progression-fixture/state-demo.json', import.meta.url), 'utf8')) as {
  done: string[];
  open_stage: number;
  deliveries: { item: string; delivered: number }[];
};

function apiState(target: string | null) {
  return {
    open_stage: demo.open_stage,
    target,
    player: { name: 'Alex' },
    completed: demo.done.map((key) => ({ key })),
    stages: [{ number: demo.open_stage, module: demo.deliveries.map((d) => ({ item: d.item, delivered: d.delivered })) }],
  };
}

async function stubGame(page: Page, initialTarget: string | null = null, refuses = false) {
  let target: string | null = initialTarget;
  const bearers: (string | undefined)[] = [];
  await page.route('**/api/embed/progression/state', async (route) => {
    bearers.push(route.request().headers()['authorization']);
    await route.fulfill({ json: apiState(target) });
  });
  await page.exposeFunction('__arfTarget', (milestone: string | null) => {
    target = milestone;
  });
  await page.addInitScript((refuses) => {
    const w = window as unknown as Record<string, unknown>;
    w.__arfRequests = [];
    w.arfforniaQuery = (q: { request: string; onSuccess: (r: string) => void; onFailure: (c: number, m: string) => void }) => {
      const request = JSON.parse(q.request) as { type: string; milestone?: string | null };
      (w.__arfRequests as unknown[]).push(request);
      if (request.type === 'session') q.onSuccess(JSON.stringify({ token: 'pe1.test.token', expires_at: Date.now() / 1000 + 900 }));
      else if (request.type === 'target' && refuses) q.onFailure(409, 'refused');
      else if (request.type === 'target') {
        void (w.__arfTarget as (m: string | null) => Promise<void>)(request.milestone ?? null).then(() => q.onSuccess('{"ok":true}'));
      } else q.onFailure(400, 'unknown request');
      return 1;
    };
  }, refuses);
  return { bearers };
}

async function openMilestone(page: Page, key: string) {
  await page.locator('.arf-pg__chip', { hasText: /^(All|Tout)$/ }).click();
  await page.locator('.arf-pg__mods').click();
  await page.locator(`.arf-pg__menu .arf-pg__chip[data-graph="${key.split('/')[0]}"]`).click();
  await page.keyboard.press('Escape');
  await page.locator(`.arf-pg__node[data-key="${key}"]`).click();
}

// Distance in px between the milestone tile and the centre of the free part of the map (the detail panel takes 380 px).
async function offCentre(page: Page, key: string): Promise<number> {
  const canvas = (await page.locator('.arf-pg__canvas').boundingBox())!;
  const tile = (await page.locator(`.arf-pg__node[data-key="${key}"] .arf-pg__tile`).boundingBox())!;
  const panelSpace = canvas.width > 900 ? 380 : 0;
  // The map starts right of the mod names (nameColumn in packages/progression-graph/src/names.ts).
  const names = canvas.width >= 1000 ? 232 : canvas.width >= 640 ? 160 : 88;
  return Math.hypot(tile.x + tile.width / 2 - (canvas.x + (names + canvas.width - panelSpace) / 2), tile.y + tile.height / 2 - (canvas.y + canvas.height / 2));
}

test.beforeEach(async ({ page }) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
});

test('the page reads the state with the token from the game and targets an available milestone', async ({ page }, testInfo) => {
  const { bearers } = await stubGame(page);
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await expect(page.locator('body > header')).toHaveCount(0);
  expect(bearers[0]).toBe('Bearer pe1.test.token');

  const available = await page.locator('.arf-pg__node.is-available').first().getAttribute('data-key');
  await openMilestone(page, available!);
  await page.locator('.embed-target', { hasText: 'Target this goal' }).click();

  await expect(page.locator(`.arf-pg__node[data-key="${available}"]`)).toHaveClass(/is-mark-target/);
  await expect(page.locator('.embed-target')).toHaveText('Targeted: click to clear');
  await expect(page.locator('.embed-target__next')).toHaveText('This is your target. Press Esc to go back to the game.');
  expect(await page.evaluate(() => (window as unknown as { __arfRequests: unknown[] }).__arfRequests)).toContainEqual({ type: 'target', milestone: available });
  await testInfo.attach('targeted', { body: await page.screenshot(), contentType: 'image/png' });
});

test('a goal the game refuses says what to do', async ({ page }) => {
  await stubGame(page, null, true);
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  await openMilestone(page, (await page.locator('.arf-pg__node.is-available').first().getAttribute('data-key'))!);
  await page.locator('.embed-target').click();

  await expect(page.locator('.embed-target__refused')).toHaveText('That did not work. Click the button again. If it fails again, press Esc, then open the graph again.');
  await expect(page.locator('.embed-target')).toBeEnabled();
});

test('a description shows no raw item id', async ({ page }) => {
  await stubGame(page);
  await page.route('**/model.json*', async (route) => {
    const response = await route.fetch();
    const model = (await response.json()) as { milestones: { description: { en: string } }[] };
    for (const milestone of model.milestones) milestone.description = { en: 'Power from water. Unlocks create:water_wheel, create:cogwheel.' };
    await route.fulfill({ response, json: model });
  });
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  await openMilestone(page, (await page.locator('.arf-pg__node.is-available').first().getAttribute('data-key'))!);

  await expect(page.locator('.arf-pg__desc')).toHaveText('Power from water.');
});

test('a locked or done milestone cannot be targeted', async ({ page }) => {
  await stubGame(page);
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  const locked = await page.locator('.arf-pg__node.is-locked').first().getAttribute('data-key');
  await openMilestone(page, locked!);
  await expect(page.locator('.embed-target')).toBeDisabled();
  await expect(page.locator('.embed-target')).toHaveText('Not available yet');

  await page.locator('.arf-pg__node.is-done').first().click();
  await expect(page.locator('.embed-target')).toHaveText('Already done');
});

test('outside the game the page shows the catalog and says where to open it', async ({ page }) => {
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  await expect(page.locator('.arf-pg__notice')).toContainText('Open this page from the game');
  await expect(page.locator('.arf-pg__node.is-available')).toHaveCount(0);
});

test('the centre tool and the T key fly to the targeted milestone', async ({ page }) => {
  const targeted = 'mekanism/mekanism_advanced_tank';
  await stubGame(page, targeted);
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  const node = page.locator(`.arf-pg__node[data-key="${targeted}"]`);
  await expect(node).toHaveClass(/is-mark-target/);
  await page.locator('.arf-pg__tool[aria-label="Fit to screen"]').click();

  await page.locator('.arf-pg__tool--target').click();

  await expect(page.locator('.arf-pg__panel h3')).toHaveText('Mekanism: Advanced Tank');
  await expect.poll(() => offCentre(page, targeted)).toBeLessThan(40);

  await page.keyboard.press('Escape');
  await page.locator('.arf-pg__tool[aria-label="Fit to screen"]').click();
  await page.keyboard.press('t');
  await expect(page.locator('.arf-pg__panel h3')).toHaveText('Mekanism: Advanced Tank');
  await expect.poll(() => offCentre(page, targeted)).toBeLessThan(40);
});

test('without a target there is no centre tool and T does nothing', async ({ page }) => {
  await stubGame(page);
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  await page.keyboard.press('t');

  await expect(page.locator('.arf-pg__tool--target')).toHaveCount(0);
  await expect(page.locator('.arf-pg__panel')).toBeHidden();
});

test('the in-game viewer names the player whose token opened it', async ({ page }) => {
  await stubGame(page);
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  await expect(page.locator('.arf-pg__brand')).toHaveText('Alex');
});

// The mod zooms the page by half the GUI scale but always leaves it at least 1280x720 CSS px.
test('at the smallest in-game size the legend and the map fit on screen', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 1280, height: 720 });
  await stubGame(page);
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  const legend = (await page.locator('.arf-pg__legend').boundingBox())!;
  const canvas = (await page.locator('.arf-pg__canvas').boundingBox())!;
  await testInfo.attach('1280x720', { body: await page.screenshot(), contentType: 'image/png' });
  expect(legend.y + legend.height).toBeLessThanOrEqual(720);
  expect(canvas.height).toBeGreaterThanOrEqual(360);
});

test('the map shows without its icons when the icon list fails, and gets them when the graph is opened again', async ({ page }) => {
  await stubGame(page);
  let failing = true;
  await page.route('**/progression-fixture/icons.json*', (route) => (failing ? route.abort() : route.continue()));
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await expect(page.locator('.arf-pg__node').first()).toBeAttached();
  await expect(page.locator('.arf-pg__node image')).toHaveCount(0);

  failing = false;
  await page.evaluate(() => window.dispatchEvent(new Event('arffornia:shown')));
  await expect(page.locator('.arf-pg__node image').first()).toBeAttached();
});

test('opening the graph again refreshes the progress without waiting for a stuck icon list', async ({ page }) => {
  await stubGame(page);
  let iconRequests = 0;
  await page.route('**/progression-fixture/icons.json*', async (route) => {
    iconRequests++;
    if (iconRequests === 1) await route.abort();
  });
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  expect(iconRequests).toBe(1);
  await expect(page.locator('.arf-pg__node.is-done')).not.toHaveCount(0);

  await page.route('**/api/embed/progression/state', (route) => route.fulfill({ json: { ...apiState(null), completed: [] } }));
  await page.evaluate(() => window.dispatchEvent(new Event('arffornia:shown')));
  await expect(page.locator('.arf-pg__node.is-done')).toHaveCount(0);
  expect(iconRequests).toBe(2);
});

test('opening the graph again retries after the milestones failed to load', async ({ page }) => {
  await stubGame(page);
  let failing = true;
  await page.route('**/progression-fixture/*.json*', (route) => (failing ? route.abort() : route.continue()));
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'error');
  await expect(page.locator('[data-error]')).toBeVisible();

  failing = false;
  await page.evaluate(() => window.dispatchEvent(new Event('arffornia:shown')));
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await expect(page.locator('.arf-pg__node').first()).toBeAttached();
});

for (const gesture of ['fit', 'wheel', 'drag'] as const) {
  test(`a ${gesture} while the map flies to the tutorial milestone keeps the view the player chose`, async ({ page }) => {
    await stubGame(page);
    await page.goto('/embed/progression?locale=en');
    await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

    // In one task, so the gesture always lands before the first frame of the flight.
    const chosen = await page.evaluate((kind) => {
      const milestone = [...document.querySelectorAll<SVGGElement>('.arf-pg__node.is-locked')].at(-1)!.dataset.key;
      window.dispatchEvent(new CustomEvent('arffornia:highlight', { detail: { milestone } }));
      const canvas = document.querySelector('.arf-pg__canvas')!;
      const pointer = (type: string, x: number) => new PointerEvent(type, { bubbles: true, pointerId: 1, button: 0, clientX: x, clientY: 400 });
      // A synthetic pointer cannot be captured.
      canvas.setPointerCapture = () => {};
      if (kind === 'fit') document.querySelector<HTMLElement>('.arf-pg__tool[aria-label="Fit to screen"]')!.click();
      else if (kind === 'wheel') canvas.dispatchEvent(new WheelEvent('wheel', { deltaY: -400, clientX: 400, clientY: 400, cancelable: true }));
      else [pointer('pointerdown', 400), pointer('pointermove', 600), pointer('pointerup', 600)].forEach((event) => canvas.dispatchEvent(event));
      return document.querySelector('.arf-pg__node')!.parentElement!.closest('[transform]')!.getAttribute('transform');
    }, gesture);
    await page.waitForTimeout(800);

    const after = await page.evaluate(() => document.querySelector('.arf-pg__node')!.parentElement!.closest('[transform]')!.getAttribute('transform'));
    expect(after).toBe(chosen);
  });
}

test('a wheel turn with Ctrl never zooms the page and still scrolls the detail panel', async ({ page }) => {
  await stubGame(page);
  await page.setViewportSize({ width: 1280, height: 480 });
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  await page.locator('.arf-pg__node.is-available').first().dispatchEvent('pointerdown', { button: 0, pointerId: 1 });
  await page.locator('.arf-pg__node.is-available').first().dispatchEvent('pointerup', { button: 0, pointerId: 1 });
  await expect(page.locator('.arf-pg__panel')).toBeVisible();
  // True when the browser is left to zoom the page.
  const turn = (selector: string) => page.locator(selector).evaluate((el) => el.dispatchEvent(new WheelEvent('wheel', { deltaY: 60, ctrlKey: true, bubbles: true, cancelable: true })));

  expect(await turn('.arf-pg__top')).toBe(false);
  expect(await turn('.arf-pg__toolbar')).toBe(false);
  expect(await turn('.arf-pg__panel h3')).toBe(false);
  expect(await page.locator('.arf-pg__panel').evaluate((el) => el.scrollTop)).toBeGreaterThan(0);
});

test('the page size is kept even when the milestones failed to load', async ({ page }) => {
  await stubGame(page);
  await page.route('**/progression-fixture/*.json*', (route) => route.abort());
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'error');

  const leftToTheBrowser = await page.locator('#progression-root').evaluate((el) => el.dispatchEvent(new WheelEvent('wheel', { deltaY: 60, ctrlKey: true, bubbles: true, cancelable: true })));

  expect(leftToTheBrowser).toBe(false);
});

test('opening the graph again keeps the mods the player picked, then the tag', async ({ page }) => {
  await stubGame(page);
  await page.route('**/progression-fixture/model.json*', async (route) => {
    const response = await route.fetch();
    const model = (await response.json()) as { graphs: { key: string; tags?: string[] }[] };
    for (const graph of model.graphs) if (graph.key === 'create') graph.tags = ['tech'];
    await route.fulfill({ response, json: model });
  });
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  const reopen = async () => {
    await page.locator('.arf-pg').evaluate((el) => el.setAttribute('data-before', ''));
    await page.evaluate(() => window.dispatchEvent(new Event('arffornia:shown')));
    await expect(page.locator('.arf-pg:not([data-before])')).toHaveCount(1);
  };
  await page.locator('.arf-pg__mods').click();
  await page.locator('.arf-pg__menu .arf-pg__chip[data-graph="mekanism"]').click();
  await page.keyboard.press('Escape');

  await reopen();
  await expect(page.locator('.arf-pg__node:not([data-key^="mekanism/"])')).toHaveCount(0);
  await expect(page.locator('.arf-pg__mods')).toHaveClass(/is-on/);

  const tag = page.locator('.arf-pg__chip--tag').first();
  await tag.click();
  await reopen();
  await expect(tag).toHaveAttribute('aria-pressed', 'true');
});
