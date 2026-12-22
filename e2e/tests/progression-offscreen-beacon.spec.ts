import { expect, test, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { proof } from './proof';

// A tutorial step (or the team's target) can point at a milestone far outside the view. A beacon pinned to the
// map edge shows which way it is; a click or Enter flies there, and the beacon goes once the milestone is in view.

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

async function stubGame(page: Page, highlight: string | null, target: string | null = null) {
  await page.route('**/api/embed/progression/state', (route) => route.fulfill({ json: apiState(target) }));
  await page.addInitScript((milestone) => {
    (window as unknown as Record<string, unknown>).arfforniaQuery = (q: { request: string; onSuccess: (r: string) => void; onFailure: (c: number, m: string) => void }) => {
      const request = JSON.parse(q.request) as { type: string };
      if (request.type === 'session') q.onSuccess(JSON.stringify({ token: 'pe1.test.token', expires_at: Date.now() / 1000 + 900 }));
      else if (request.type === 'highlight') q.onSuccess(JSON.stringify({ milestone }));
      else q.onFailure(400, 'unknown request');
      return 1;
    };
  }, highlight);
}

async function farKey(page: Page): Promise<string> {
  const probe = await page.context().newPage();
  await stubGame(probe, null);
  await probe.goto('/embed/progression?locale=en');
  await expect(probe.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  const key = (await probe.locator('.arf-pg__node.is-locked').last().getAttribute('data-key'))!;
  await probe.close();
  return key;
}

async function open(page: Page) {
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
}

// Zooming in on the top-left corner, then dragging the map right, leaves the last locked milestone far off to the right.
async function lookAway(page: Page) {
  await page.locator('.arf-pg__tool[aria-label="Fit to screen"]').click();
  const canvas = (await page.locator('.arf-pg__canvas').boundingBox())!;
  await page.mouse.move(canvas.x + 40, canvas.y + 40);
  await page.mouse.wheel(0, -2500);
  const y = canvas.y + canvas.height / 2;
  await page.mouse.move(canvas.x + canvas.width * 0.2, y);
  await page.mouse.down();
  await page.mouse.move(canvas.x + canvas.width * 0.8, y, { steps: 8 });
  await page.mouse.up();
}

async function tileInView(page: Page, key: string): Promise<boolean> {
  const canvas = (await page.locator('.arf-pg__canvas').boundingBox())!;
  const tile = await page.locator(`.arf-pg__node[data-key="${key}"] .arf-pg__tile`).boundingBox();
  if (!tile) return false;
  return tile.x >= canvas.x && tile.x + tile.width <= canvas.x + canvas.width && tile.y >= canvas.y && tile.y + tile.height <= canvas.y + canvas.height;
}

async function bearing(page: Page, key: string): Promise<{ expected: number; shown: number }> {
  const beacon = page.locator(`.arf-pg__beacon[data-key="${key}"]`);
  const box = (await beacon.boundingBox())!;
  const tile = (await page.locator(`.arf-pg__node[data-key="${key}"] .arf-pg__tile`).boundingBox())!;
  const expected = (Math.atan2(tile.y + tile.height / 2 - (box.y + box.height / 2), tile.x + tile.width / 2 - (box.x + box.width / 2)) * 180) / Math.PI;
  return { expected, shown: Number(await beacon.getAttribute('data-angle')) };
}

test('a tutorial milestone off screen gets a beacon that points at it and flies there on click', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 1280, height: 720 });
  const far = await farKey(page);
  await stubGame(page, far);
  await open(page);
  await expect.poll(() => tileInView(page, far)).toBe(true);
  const beacon = page.locator(`.arf-pg__beacon[data-key="${far}"]`);
  await expect(beacon).toBeHidden();

  await lookAway(page);

  await expect.poll(() => tileInView(page, far)).toBe(false);
  await expect(beacon).toBeVisible();
  await expect(beacon).toHaveClass(/arf-pg__beacon--tutorial/);
  const { expected, shown } = await bearing(page, far);
  expect(Math.abs(expected - shown)).toBeLessThan(8);
  expect(shown).toBeGreaterThan(-90);
  expect(shown).toBeLessThan(90);
  const canvas = (await page.locator('.arf-pg__canvas').boundingBox())!;
  const box = (await beacon.boundingBox())!;
  expect(box.x).toBeGreaterThanOrEqual(canvas.x);
  expect(box.x + box.width).toBeLessThanOrEqual(canvas.x + canvas.width);
  expect(box.y + box.height).toBeLessThanOrEqual(canvas.y + canvas.height);
  await proof(page, testInfo, 'offscreen-beacon-before-click');

  await beacon.click();

  await expect.poll(() => tileInView(page, far)).toBe(true);
  await expect(beacon).toBeHidden();
  await expect(page.locator(`.arf-pg__node[data-key="${far}"]`)).toBeFocused();
  await proof(page, testInfo, 'offscreen-beacon-after-click');
});

test('the beacon works from the keyboard', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 720 });
  const far = await farKey(page);
  await stubGame(page, far);
  await open(page);
  await lookAway(page);
  const beacon = page.locator(`.arf-pg__beacon[data-key="${far}"]`);
  await expect(beacon).toBeVisible();
  await expect(beacon).toHaveAttribute('aria-label', /off screen/);

  await beacon.focus();
  await page.keyboard.press('Enter');

  await expect.poll(() => tileInView(page, far)).toBe(true);
  await expect(beacon).toBeHidden();
});

test('with reduced motion the beacon jumps to the milestone and nothing pulses', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.setViewportSize({ width: 1280, height: 720 });
  const far = await farKey(page);
  await stubGame(page, far);
  await open(page);
  await lookAway(page);
  const beacon = page.locator(`.arf-pg__beacon[data-key="${far}"]`);
  await expect(beacon).toBeVisible();
  expect(await beacon.locator('.arf-pg__beacon-arrow').evaluate((el) => getComputedStyle(el).animationName)).toBe('none');

  await beacon.click();

  expect(await tileInView(page, far)).toBe(true);
  await expect(beacon).toBeHidden();
});

test('the targeted milestone gets its own beacon when it is off screen', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 720 });
  const far = await farKey(page);
  await stubGame(page, null, far);
  await open(page);

  await lookAway(page);

  const beacon = page.locator(`.arf-pg__beacon[data-key="${far}"]`);
  await expect(beacon).toBeVisible();
  await expect(beacon).toHaveClass(/arf-pg__beacon--target/);
});

test('no beacon without a tutorial highlight or a target', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 720 });
  await stubGame(page, null);
  await open(page);

  await lookAway(page);

  await expect(page.locator('.arf-pg__beacon')).toHaveCount(0);
});

for (const [width, height] of [[854, 480], [1280, 720], [1920, 1080], [3840, 2160]] as const) {
  test(`the beacon stays inside the map and readable at ${width}x${height}`, async ({ page }, testInfo) => {
    await page.setViewportSize({ width, height });
    const far = await farKey(page);
    await stubGame(page, far);
    await open(page);

    await lookAway(page);

    const beacon = page.locator(`.arf-pg__beacon[data-key="${far}"]`);
    await expect(beacon).toBeVisible();
    const canvas = (await page.locator('.arf-pg__canvas').boundingBox())!;
    const box = (await beacon.boundingBox())!;
    expect(box.x).toBeGreaterThanOrEqual(canvas.x);
    expect(box.y).toBeGreaterThanOrEqual(canvas.y);
    expect(box.x + box.width).toBeLessThanOrEqual(canvas.x + canvas.width);
    expect(box.y + box.height).toBeLessThanOrEqual(canvas.y + canvas.height);
    const tools = (await page.locator('.arf-pg__tools').boundingBox())!;
    const overlapsTools = box.x < tools.x + tools.width && box.x + box.width > tools.x && box.y < tools.y + tools.height && box.y + box.height > tools.y;
    expect(overlapsTools).toBe(false);
    await proof(page, testInfo, `offscreen-beacon-${width}x${height}`);
  });
}

test('the website viewer shows a beacon toward the player target', async ({ page }, testInfo) => {
  await page.setViewportSize({ width: 1280, height: 720 });
  const far = await farKey(page);
  await page.route('**/progression-fixture/state-demo.json', async (route) => {
    const response = await route.fetch();
    route.fulfill({ response, json: { ...(await response.json()), target: far } });
  });
  await page.goto('/progression/E2E_Gold?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  await lookAway(page);

  const beacon = page.locator(`.arf-pg__beacon[data-key="${far}"]`);
  await expect(beacon).toBeVisible();
  await proof(page, testInfo, 'offscreen-beacon-website');
  await beacon.click();
  await expect.poll(() => tileInView(page, far)).toBe(true);
  await expect(beacon).toBeHidden();
});
