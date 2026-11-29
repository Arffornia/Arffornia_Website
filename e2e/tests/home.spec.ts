import { expect, test } from '@playwright/test';
import { proof } from './proof';

// Home page of the direction 6 redesign. Board data comes from Database\Seeders\E2ESeeder.

test('the podium carousel steps through the four boards', async ({ page }, testInfo) => {
  await page.goto('/');
  const podium = page.locator('[data-podium]');
  const title = podium.locator('[data-podium-title]');
  const visible = podium.locator('[data-podium-slide]:not([hidden])');

  await expect(title).toHaveText('Most milestones');
  await expect(visible.locator('[data-rank="1"] [data-podium-name]')).toHaveText('E2E_Silver');

  await podium.locator('[data-podium-next]').click();
  await expect(title).toHaveText('Highest score');
  await expect(visible).toHaveAttribute('data-board', 'score');
  await expect(visible.locator('[data-rank="1"] [data-podium-name]')).toHaveText('E2E_Gold');

  await podium.locator('[data-podium-dot="3"]').click();
  await expect(visible).toHaveAttribute('data-board', 'deliveries');
  await expect(podium.locator('[data-podium-dot="3"]')).toHaveAttribute('aria-pressed', 'true');

  await podium.locator('[data-podium-next]').click();
  await expect(visible).toHaveAttribute('data-board', 'milestones');
  await proof(podium, testInfo, 'podium-milestones');
});

test('the podium turns on its own unless the visitor asked for reduced motion', async ({ browser }) => {
  for (const reducedMotion of ['no-preference', 'reduce'] as const) {
    const context = await browser.newContext({ reducedMotion });
    const page = await context.newPage();
    await page.clock.install();
    await page.goto('/');
    await page.mouse.move(0, 0);

    await page.clock.runFor(3600);

    const board = await page.locator('[data-podium-slide]:not([hidden])').getAttribute('data-board');
    expect(board, reducedMotion).toBe(reducedMotion === 'reduce' ? 'milestones' : 'score');
    await context.close();
  }
});

test('the podium loops back to the first board and keeps going', async ({ page }) => {
  await page.clock.install();
  await page.goto('/');
  await page.mouse.move(0, 0);
  const board = () => page.locator('[data-podium-slide]:not([hidden])').getAttribute('data-board');

  const order = ['milestones', 'score', 'streak', 'deliveries'];
  let at = order.indexOf((await board())!);

  for (let step = 0; step < 6; step++) {
    await page.clock.runFor(3500);
    at = (at + 1) % order.length;
    expect(await board(), `step ${step}`).toBe(order[at]);
  }
});

test('the podium holds while hovered or focused and starts again afterwards', async ({ page }) => {
  await page.clock.install();
  await page.goto('/');
  const podium = page.locator('[data-podium]');
  const board = () => page.locator('[data-podium-slide]:not([hidden])').getAttribute('data-board');

  await podium.hover();
  const hovered = await board();
  await page.clock.runFor(10_000);
  expect(await board()).toBe(hovered);

  await podium.locator('[data-podium-next]').focus();
  await page.mouse.move(0, 0);
  const focused = await board();
  await page.clock.runFor(10_000);
  expect(await board()).toBe(focused);

  await page.evaluate(() => (document.activeElement as HTMLElement | null)?.blur());
  await page.clock.runFor(3600);
  expect(await board()).not.toBe(focused);
});

test('the podium holds while the tab is hidden', async ({ page }) => {
  await page.clock.install();
  await page.goto('/');
  await page.mouse.move(0, 0);

  const board = () => page.locator('[data-podium-slide]:not([hidden])').getAttribute('data-board');

  await page.evaluate(() => {
    Object.defineProperty(document, 'hidden', { configurable: true, get: () => true });
    document.dispatchEvent(new Event('visibilitychange'));
  });
  const hidden = await board();
  await page.clock.runFor(10_000);

  expect(await board()).toBe(hidden);
});

test('every podium and streak entry draws the player in 3D from their skin, by UUID', async ({ page }) => {
  await page.goto('/');

  const skins = await page.locator('.home-halls [data-mc-skin]').evaluateAll((nodes) => nodes.map((node) => node.getAttribute('data-mc-skin')));

  // Three boards of three, deliveries has two (E2E_Bronze delivered nothing), and three current streaks.
  expect(skins.length).toBe(3 * 3 + 2 + 3);
  for (const skin of skins) expect(skin).toMatch(/^https:\/\/minotar\.net\/skin\/0{31}[1-3]$/);
  await expect(page.locator('.home-halls img[src*="mc-heads"], .home-halls img[src*="minotar"]')).toHaveCount(0);
});

test('a title screen splash changes every six seconds, but not with reduced motion', async ({ browser }, testInfo) => {
  for (const reducedMotion of ['no-preference', 'reduce'] as const) {
    const context = await browser.newContext({ reducedMotion, viewport: { width: 1440, height: 900 } });
    const page = await context.newPage();
    await page.clock.install();
    await page.goto('/');
    const tip = page.locator('[data-tip-text]');
    const first = await tip.textContent();

    await page.clock.runFor(6500);

    if (reducedMotion === 'reduce') await expect(tip).toHaveText(first!);
    else await expect(tip).not.toHaveText(first!);
    if (reducedMotion === 'no-preference') await proof(page.locator('.home-hero__copy'), testInfo, 'home-tip');
    await context.close();
  }
});

test('a player who left the rankings is on no board', async ({ page }) => {
  await page.goto('/');

  await expect(page.locator('.home-halls')).not.toContainText('E2E_Hidden');
});

test('reduced motion gets the still hero image, others the loop over it', async ({ browser }, testInfo) => {
  for (const reducedMotion of ['reduce', 'no-preference'] as const) {
    const context = await browser.newContext({ reducedMotion, viewport: { width: 1440, height: 900 } });
    const page = await context.newPage();
    await page.goto('/');
    const still = page.locator('[data-hero-img]');
    await expect(still).toHaveJSProperty('complete', true);
    expect(await still.evaluate((img: HTMLImageElement) => img.currentSrc)).toMatch(/\/images\/hero\/\w+\/wide-\d+\.webp$/);
    const video = page.locator('[data-hero-video]');

    if (reducedMotion === 'reduce') {
      await expect(video).toBeHidden();
      expect(await video.getAttribute('src')).toBeNull();
      await proof(page, testInfo, 'hero-reduced-motion');
    } else {
      await expect(video).toHaveClass(/is-playing/);
      expect(await video.evaluate((v: HTMLVideoElement) => v.currentSrc)).toMatch(/\/images\/hero\/\w+\/wide-\d+\.(webm|mp4)$/);
    }
    await context.close();
  }
});

test('phones get the tall loop', async ({ browser }) => {
  const context = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 });
  const page = await context.newPage();
  await page.goto('/');

  const video = page.locator('[data-hero-video]');

  await expect(video).toHaveClass(/is-playing/);
  expect(await video.evaluate((v: HTMLVideoElement) => v.currentSrc)).toMatch(/\/tall-832\.(webm|mp4)$/);
  await context.close();
});

test('"another factory" switches the hero still and loop together', async ({ page }) => {
  await page.goto('/');
  const name = page.locator('[data-hero-name]');
  const before = await name.textContent();

  await page.locator('[data-hero-next]').click();

  await expect(name).not.toHaveText(before!);
  const [img, video] = await page.evaluate(() => [
    document.querySelector<HTMLImageElement>('[data-hero-img]')!.getAttribute('src')!,
    document.querySelector<HTMLVideoElement>('[data-hero-video]')!.getAttribute('src')!,
  ]);
  expect(video.replace(/\/[^/]+$/, '')).toBe(img.replace(/\/[^/]+$/, ''));
});

test('the tree counts sit under the tree image, not over it', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto('/');

  const image = await page.locator('.home-tree__image img:visible').boundingBox();
  const counts = await page.locator('.home-tree__counts').boundingBox();

  expect(counts!.y).toBeGreaterThanOrEqual(image!.y + image!.height - 1);
});

test('the pause button stops the podium on touch screens and starts it again', async ({ page }) => {
  await page.clock.install();
  await page.goto('/');
  const pause = page.locator('[data-podium-pause]');
  const board = () => page.locator('[data-podium-slide]:not([hidden])').getAttribute('data-board');

  await pause.tap().catch(() => pause.dispatchEvent('click'));
  await page.evaluate(() => (document.activeElement as HTMLElement | null)?.blur());
  await page.mouse.move(0, 0);
  const paused = await board();
  await page.clock.runFor(10_000);

  await expect(pause).toHaveAttribute('aria-pressed', 'true');
  expect(await board()).toBe(paused);
  await pause.dispatchEvent('click');
  await page.evaluate(() => (document.activeElement as HTMLElement | null)?.blur());
  await page.clock.runFor(3600);
  expect(await board()).not.toBe(paused);
});
