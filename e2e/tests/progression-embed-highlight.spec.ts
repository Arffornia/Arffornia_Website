import { expect, test, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { proof } from './proof';

// A tutorial step points at a milestone card in the in-game viewer (spec 023): the mod answers the `highlight`
// bridge request when the page opens and sends `arffornia:highlight` while it is open. The card pulses, the others dim.

const demo = JSON.parse(readFileSync(new URL('../../public/progression-fixture/state-demo.json', import.meta.url), 'utf8')) as {
  done: string[];
  open_stage: number;
  deliveries: { item: string; delivered: number }[];
};

const apiState = {
  open_stage: demo.open_stage,
  target: null,
  player: { name: 'Alex' },
  completed: demo.done.map((key) => ({ key })),
  stages: [{ number: demo.open_stage, module: demo.deliveries.map((d) => ({ item: d.item, delivered: d.delivered })) }],
};

type Answer = { milestone: string | null } | 'failure';

async function stubGame(page: Page, highlight: Answer) {
  await page.route('**/api/embed/progression/state', (route) => route.fulfill({ json: apiState }));
  await page.addInitScript((initial) => {
    const w = window as unknown as Record<string, unknown>;
    w.arfforniaQuery = (q: { request: string; onSuccess: (r: string) => void; onFailure: (c: number, m: string) => void }) => {
      const request = JSON.parse(q.request) as { type: string };
      if (request.type === 'session') q.onSuccess(JSON.stringify({ token: 'pe1.test.token', expires_at: Date.now() / 1000 + 900 }));
      else if (request.type === 'highlight') {
        if (initial === 'failure') q.onFailure(404, 'unknown request');
        else q.onSuccess(JSON.stringify(initial));
      } else q.onFailure(400, 'unknown request');
      return 1;
    };
  }, highlight);
}

async function ready(page: Page) {
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
}

const opacity = (page: Page, key: string) =>
  page.locator(`.arf-pg__node[data-key="${key}"]`).evaluate((el) => Number(getComputedStyle(el).opacity));

async function keys(page: Page, state: 'available' | 'locked') {
  return page.locator(`.arf-pg__node.is-${state}`).evaluateAll((nodes) => nodes.slice(0, 2).map((n) => (n as SVGElement).dataset.key!));
}

test.beforeEach(async ({ page }) => {
  await page.setViewportSize({ width: 1600, height: 1000 });
});

test('the card a tutorial step points at pulses and the other cards dim', async ({ page }, testInfo) => {
  await stubGame(page, { milestone: null });
  await ready(page);
  const [card, other] = await keys(page, 'available');
  await page.evaluate((key) => window.dispatchEvent(new CustomEvent('arffornia:highlight', { detail: { milestone: key } })), card);

  const node = page.locator(`.arf-pg__node[data-key="${card}"]`);
  await expect(node).toHaveClass(/is-mark-tutorial/);
  await expect(page.locator('.arf-pg__node.is-mark-tutorial')).toHaveCount(1);
  await expect.poll(() => opacity(page, other)).toBeLessThan(0.4);
  expect(await opacity(page, card)).toBe(1);
  const animation = await node.locator('.arf-pg__glow').evaluate((el) => getComputedStyle(el).animationName);
  expect(animation).toBe('arf-pg-pulse');
  await proof(page, testInfo, 'embed-highlight');
});

test('a highlight set before the page opened shows as soon as the game answers', async ({ page }) => {
  await page.route('**/api/embed/progression/state', (route) => route.fulfill({ json: apiState }));
  await page.goto('/embed/progression?locale=en');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
  const key = await page.locator('.arf-pg__node').first().getAttribute('data-key');
  await stubGame(page, { milestone: key });

  await ready(page);

  await expect(page.locator(`.arf-pg__node[data-key="${key}"]`)).toHaveClass(/is-mark-tutorial/);
});

test('a locked card can be highlighted too, and stays fully visible', async ({ page }) => {
  const probe = await page.context().newPage();
  await stubGame(probe, { milestone: null });
  await ready(probe);
  const [locked] = await keys(probe, 'locked');
  await probe.close();
  await stubGame(page, { milestone: locked });

  await ready(page);

  await expect(page.locator(`.arf-pg__node[data-key="${locked}"]`)).toHaveClass(/is-mark-tutorial/);
  expect(await opacity(page, locked)).toBe(1);
});

test('the highlight moves to another card and clears when the step ends', async ({ page }) => {
  await stubGame(page, { milestone: null });
  await ready(page);
  const [first, second] = await keys(page, 'available');
  const send = (milestone: string | null) => page.evaluate((m) => window.dispatchEvent(new CustomEvent('arffornia:highlight', { detail: { milestone: m } })), milestone);

  await send(first);
  await expect(page.locator(`.arf-pg__node[data-key="${first}"]`)).toHaveClass(/is-mark-tutorial/);
  await send(second);
  await expect(page.locator(`.arf-pg__node[data-key="${second}"]`)).toHaveClass(/is-mark-tutorial/);
  await expect(page.locator(`.arf-pg__node[data-key="${first}"]`)).not.toHaveClass(/is-mark-tutorial/);
  await send(null);

  await expect(page.locator('.arf-pg__node.is-mark-tutorial')).toHaveCount(0);
  await expect.poll(() => opacity(page, first)).toBe(1);
});

test('the view flies to a highlighted card that is off screen', async ({ page }) => {
  await stubGame(page, { milestone: null });
  await ready(page);
  await page.locator('.arf-pg__tool[aria-label="Fit to screen"]').click();
  const far = await page.locator('.arf-pg__node.is-locked').last().getAttribute('data-key');
  const canvas = (await page.locator('.arf-pg__canvas').boundingBox())!;
  const inView = async () => {
    const tile = (await page.locator(`.arf-pg__node[data-key="${far}"] .arf-pg__tile`).boundingBox())!;
    return tile.x >= canvas.x && tile.x + tile.width <= canvas.x + canvas.width && tile.y >= canvas.y && tile.y + tile.height <= canvas.y + canvas.height;
  };
  await page.mouse.move(canvas.x + 40, canvas.y + 40);
  await page.mouse.wheel(0, -2500);
  await expect.poll(inView).toBe(false);

  await page.evaluate((key) => window.dispatchEvent(new CustomEvent('arffornia:highlight', { detail: { milestone: key } })), far);

  await expect.poll(inView).toBe(true);
});

test('a game that does not know the highlight request leaves the page working', async ({ page }) => {
  await stubGame(page, 'failure');

  await ready(page);

  await expect(page.locator('.arf-pg__node.is-mark-tutorial')).toHaveCount(0);
  await expect(page.locator('.arf-pg__node.is-available').first()).toBeVisible();
});

test('without the game bridge there is no highlight', async ({ page }) => {
  await ready(page);

  await expect(page.locator('.arf-pg__node.is-mark-tutorial')).toHaveCount(0);
});
