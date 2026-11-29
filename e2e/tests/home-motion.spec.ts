import { expect, test, type Page } from '@playwright/test';
import { proof } from './proof';

// Home motion (resources/js/home-motion.ts, public/css/pages/home-motion.css): reveals never stand between a reader
// and the content.

// Script-driven reveals only: the CSS loops of the site (hazard stripes, podium slide) are not part of this.
const runningReveals = (page: Page) =>
  page.evaluate(() => document.getAnimations().filter((a) => !('animationName' in a) && a.playState === 'running').length);

const hiddenTargets = (page: Page) =>
  page.evaluate(() =>
    [...document.querySelectorAll<HTMLElement>('[data-motion]')]
      .filter((el) => {
        const style = getComputedStyle(el);
        return style.opacity !== '1' || style.transform !== 'none';
      })
      .map((el) => el.dataset.motion),
  );

async function bottom(page: Page): Promise<number> {
  return page.evaluate(() => document.documentElement.scrollHeight - innerHeight);
}

test('jumping to the bottom shows every section complete within 100 ms', async ({ page }, testInfo) => {
  await page.goto('/');
  await page.waitForTimeout(800);

  expect(await page.locator('[data-motion]').count()).toBeGreaterThan(10);
  await page.keyboard.press('End');
  await page.waitForTimeout(100);

  expect(await runningReveals(page)).toBe(0);
  expect(await hiddenTargets(page)).toEqual([]);
  await proof(page, testInfo, 'home-motion-jump-bottom');
});

test('a held wheel never leaves a section half drawn', async ({ page }) => {
  await page.goto('/');
  await page.waitForTimeout(800);
  const end = await bottom(page);

  while ((await page.evaluate(() => scrollY)) < end - 5) await page.mouse.wheel(0, 400);
  await page.waitForTimeout(100);

  expect(await runningReveals(page)).toBe(0);
  expect(await hiddenTargets(page)).toEqual([]);
});

test('reading with a mouse wheel plays the reveals where the eye is', async ({ page }) => {
  await page.goto('/');
  await page.waitForTimeout(800);
  const end = await bottom(page);
  const seen: { role: string; top: number; bottom: number }[] = [];

  while ((await page.evaluate(() => scrollY)) < end - 5) {
    await page.mouse.wheel(0, 100);
    await page.waitForTimeout(100);
    seen.push(
      ...(await page.evaluate(() =>
        [...document.querySelectorAll<HTMLElement>('[data-motion]')]
          .filter((el) => el.getAnimations({ subtree: true }).some((a) => !('animationName' in a) && a.playState === 'running' && Number(a.currentTime) > 0))
          .map((el) => ({ role: el.dataset.motion ?? '', top: el.getBoundingClientRect().top / innerHeight, bottom: el.getBoundingClientRect().bottom / innerHeight })),
      )),
    );
  }

  // Every reveal in progress is on screen, and most started at the trigger line (78 %); the last sections of the
  // page, which can never reach that line, play when the wheel stops.
  expect(seen.length).toBeGreaterThan(0);
  expect(seen.filter(({ top, bottom }) => bottom <= 0 || top >= 1)).toEqual([]);
  expect(seen.filter(({ top }) => top < 0.8).length).toBeGreaterThan(seen.length / 2);
  await page.waitForTimeout(1200);
  expect(await hiddenTargets(page)).toEqual([]);
});

test('with reduced motion nothing on the home page animates', async ({ browser }) => {
  const context = await browser.newContext({ reducedMotion: 'reduce' });
  const page = await context.newPage();
  await page.goto('/');
  const end = await bottom(page);
  let animated = 0;

  while ((await page.evaluate(() => scrollY)) < end - 5) {
    await page.mouse.wheel(0, 100);
    await page.waitForTimeout(60);
    animated += await runningReveals(page);
  }

  expect(animated).toBe(0);
  expect(await page.evaluate(() => getComputedStyle(document.querySelector('.home-hero__copy > *')!).animationName)).toBe('none');
  await context.close();
});
