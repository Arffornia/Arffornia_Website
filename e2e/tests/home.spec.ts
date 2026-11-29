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

    await page.clock.runFor(6500);

    const board = await page.locator('[data-podium-slide]:not([hidden])').getAttribute('data-board');
    expect(board, reducedMotion).toBe(reducedMotion === 'reduce' ? 'milestones' : 'score');
    await context.close();
  }
});

test('a player who left the rankings is on no board', async ({ page }) => {
  await page.goto('/');

  await expect(page.locator('.home-halls')).not.toContainText('E2E_Hidden');
});

test('reduced motion gets the still hero image, others the animated loop', async ({ browser }, testInfo) => {
  for (const reducedMotion of ['reduce', 'no-preference'] as const) {
    const context = await browser.newContext({ reducedMotion, viewport: { width: 1440, height: 900 } });
    const page = await context.newPage();
    await page.goto('/');
    const hero = page.locator('[data-hero-img]');
    await expect(hero).toHaveJSProperty('complete', true);

    const src = await hero.evaluate((img: HTMLImageElement) => img.currentSrc);

    if (reducedMotion === 'reduce') {
      expect(src).toMatch(/\/images\/hero\/\w+-still\.webp$/);
      await proof(page, testInfo, 'hero-reduced-motion');
    } else {
      expect(src).toMatch(/\/images\/hero\/\w+\.webp$/);
      expect(src).not.toContain('-still');
    }
    await context.close();
  }
});

test('"another factory" switches the hero loop and keeps a still for reduced motion', async ({ page }) => {
  await page.goto('/');
  const name = page.locator('[data-hero-name]');
  const before = await name.textContent();

  await page.locator('[data-hero-next]').click();

  await expect(name).not.toHaveText(before!);
  const [src, still] = await page.evaluate(() => [
    document.querySelector<HTMLImageElement>('[data-hero-img]')!.getAttribute('src'),
    document.querySelector<HTMLSourceElement>('[data-hero-still]')!.srcset,
  ]);
  expect(still).toBe(src!.replace('.webp', '-still.webp'));
});

test('the tree counts sit under the tree image, not over it', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto('/');

  const image = await page.locator('.home-tree__image img:visible').boundingBox();
  const counts = await page.locator('.home-tree__counts').boundingBox();

  expect(counts!.y).toBeGreaterThanOrEqual(image!.y + image!.height - 1);
});
