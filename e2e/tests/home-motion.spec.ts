import { expect, test, type Page } from '@playwright/test';
import { proof } from './proof';

// Home motion (resources/js/home-motion.ts, public/css/pages/home-motion.css): reveals never stand between a reader
// and the content.

// Script reveals not finished yet, armed ones (paused in their first frame) included. The CSS animations and
// transitions of the site (hazard stripes, podium slide, hero video fade) are not reveals.
const pendingReveals = (page: Page) =>
  page.evaluate(() =>
    document.getAnimations().filter((a) => !(a instanceof CSSAnimation || a instanceof CSSTransition) && a.playState !== 'finished').length,
  );

const hiddenTargets = (page: Page) =>
  page.evaluate(() =>
    [...document.querySelectorAll<HTMLElement>('[data-motion]')]
      .filter((el) => {
        const style = getComputedStyle(el);
        return style.opacity !== '1' || style.transform !== 'none';
      })
      .map((el) => el.dataset.motion),
  );

const unsettledOnScreen = (page: Page) =>
  page.evaluate(() =>
    [...document.querySelectorAll<HTMLElement>('[data-motion]')]
      .filter((el) => {
        const box = el.getBoundingClientRect();
        const style = getComputedStyle(el);
        const pending = el.getAnimations({ subtree: true }).some((a) => !(a instanceof CSSAnimation || a instanceof CSSTransition) && a.playState !== 'finished');
        return box.top < innerHeight && box.bottom > 0 && (pending || style.opacity !== '1' || style.transform !== 'none');
      })
      .map((el) => el.dataset.motion),
  );

async function bottom(page: Page): Promise<number> {
  return page.evaluate(() => document.documentElement.scrollHeight - innerHeight);
}

async function home(page: Page): Promise<void> {
  await page.goto('/');
  await page.waitForTimeout(800);
  expect(await page.locator('[data-motion]').count()).toBeGreaterThan(10);
}

test('jumping to the bottom shows every section complete within 100 ms', async ({ page }, testInfo) => {
  await home(page);

  await page.keyboard.press('End');
  await page.waitForTimeout(100);

  expect(await pendingReveals(page)).toBe(0);
  expect(await hiddenTargets(page)).toEqual([]);
  await proof(page, testInfo, 'home-motion-jump-bottom');
});

test('a fast scroll never leaves a section half drawn', async ({ page }) => {
  await home(page);

  // 300 px a frame, about 18 000 px/s, in the page so the speed does not depend on the test runner
  await page.evaluate(
    () =>
      new Promise<void>((done) => {
        const step = (): void => {
          scrollBy(0, 300);
          if (scrollY + innerHeight >= document.documentElement.scrollHeight - 1) done();
          else requestAnimationFrame(step);
        };
        requestAnimationFrame(step);
      }),
  );
  await page.waitForTimeout(100);

  expect(await pendingReveals(page)).toBe(0);
  expect(await hiddenTargets(page)).toEqual([]);
});

test('reading with a mouse wheel plays the reveals where the eye is', async ({ page }) => {
  await home(page);
  const end = await bottom(page);
  const seen: { role: string; top: number; bottom: number }[] = [];

  while ((await page.evaluate(() => scrollY)) < end - 5) {
    await page.mouse.wheel(0, 100);
    await page.waitForTimeout(100);
    seen.push(
      ...(await page.evaluate(() =>
        [...document.querySelectorAll<HTMLElement>('[data-motion]')]
          .filter((el) =>
            el.getAnimations({ subtree: true }).some((a) => !(a instanceof CSSAnimation || a instanceof CSSTransition) && a.playState === 'running' && Number(a.currentTime) > 0),
          )
          .map((el) => {
            const box = el.getBoundingClientRect();
            return { role: el.dataset.motion ?? '', top: box.top / innerHeight, bottom: box.bottom / innerHeight };
          }),
      )),
    );
  }

  // Every reveal in progress is on screen, and most started at the trigger line (78 %); the last sections of the
  // page, which can never reach that line, play when the wheel stops.
  expect(seen.length).toBeGreaterThan(0);
  expect(seen.filter(({ top, bottom }) => bottom <= 0 || top >= 1)).toEqual([]);
  expect(seen.filter(({ top }) => top < 0.8).length).toBeGreaterThan(seen.length / 2);
  await page.waitForTimeout(1200);
  expect(await pendingReveals(page)).toBe(0);
});

test('a section that comes on screen without a scroll still shows up', async ({ page }) => {
  await home(page);
  const tree = page.locator('[data-motion="tree"]');
  // stop with the tree just below the screen, where it is armed
  while ((await tree.evaluate((el) => el.getBoundingClientRect().top / innerHeight)) > 1.1) {
    await page.mouse.wheel(0, 40);
    await page.waitForTimeout(60);
  }
  await page.waitForTimeout(500);

  const size = page.viewportSize()!;
  await page.setViewportSize({ width: size.width, height: size.height + 260 });
  await page.waitForTimeout(1300);

  expect(await tree.evaluate((el) => el.getBoundingClientRect().top < innerHeight)).toBe(true);
  // only the tree: the taller screen may arm the next section just below it, which is expected
  expect(
    await tree.evaluate((el) =>
      el.getAnimations({ subtree: true }).filter((a) => !(a instanceof CSSAnimation || a instanceof CSSTransition) && a.playState !== 'finished').length,
    ),
  ).toBe(0);
  expect(await tree.evaluate((el) => getComputedStyle(el).opacity)).toBe('1');
});

const revealsOn = (page: Page, role: string) =>
  page.locator(`[data-motion="${role}"]`).first().evaluate(
    (el) => el.getAnimations({ subtree: true }).filter((a) => !(a instanceof CSSAnimation || a instanceof CSSTransition) && a.playState === 'running').length,
  );

async function wheelUntil(page: Page, role: string, delta: number, done: (top: number) => boolean, onStep?: () => Promise<void>): Promise<void> {
  const el = page.locator(`[data-motion="${role}"]`).first();
  for (let i = 0; i < 200 && !done(await el.evaluate((node) => node.getBoundingClientRect().top / innerHeight)); i++) {
    await page.mouse.wheel(0, delta);
    await page.waitForTimeout(90);
    await onStep?.();
  }
}

test('a section replays its reveal each time it comes back up from below', async ({ page }) => {
  await home(page);
  let plays = 0;
  const watch = async (): Promise<void> => { if ((await revealsOn(page, 'tree')) > 0) plays++; };

  // down: the tree plays a first time
  await wheelUntil(page, 'tree', 100, (top) => top < 0.3, watch);
  await page.waitForTimeout(900);
  const firstPass = plays;
  // up, until the tree is well below the screen
  plays = 0;
  await wheelUntil(page, 'tree', -100, (top) => top > 1.3, watch);
  await page.waitForTimeout(400);
  const goingUp = plays;
  // down again: it plays once more
  plays = 0;
  await wheelUntil(page, 'tree', 100, (top) => top < 0.3, watch);
  // The next section may stop on screen under its trigger line: it then plays IDLE_MS later, within SECTION_BUDGET.
  await page.waitForTimeout(1300);

  expect(firstPass).toBeGreaterThan(0);
  expect(goingUp).toBe(0);
  expect(plays).toBeGreaterThan(0);
  // the next section may already be armed just below the screen, which is expected
  expect(await unsettledOnScreen(page)).toEqual([]);
});

test('a section hovering at the bottom edge does not replay or flicker', async ({ page }) => {
  await home(page);
  const tree = page.locator('[data-motion="tree"]');
  await wheelUntil(page, 'tree', 100, (top) => top < 0.5);
  await page.waitForTimeout(900);
  // back down to the edge, partly visible, then wiggle around it without leaving the arming margin
  await wheelUntil(page, 'tree', -40, (top) => top > 0.92);
  await page.waitForTimeout(300);
  let replays = 0;
  const opacities: string[] = [];

  for (const delta of [60, -60, 80, -80, 100, -100, 40, -40]) {
    await page.mouse.wheel(0, delta);
    await page.waitForTimeout(120);
    replays += await revealsOn(page, 'tree');
    opacities.push(await tree.evaluate((el) => getComputedStyle(el).opacity));
  }

  expect(await tree.evaluate((el) => el.getBoundingClientRect().top / innerHeight)).toBeLessThan(1.15);
  expect(replays).toBe(0);
  expect(new Set(opacities)).toEqual(new Set(['1']));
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
    animated += await pendingReveals(page);
  }

  expect(animated).toBe(0);
  expect(await page.evaluate(() => getComputedStyle(document.querySelector('.home-hero__copy > *')!).animationName)).toBe('none');
  await context.close();
});
