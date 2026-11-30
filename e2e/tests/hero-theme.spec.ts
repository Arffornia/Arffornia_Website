import { expect, test, type Page } from '@playwright/test';
import { proof } from './proof';

// The hero has a night loop for the dark theme and a day loop for the light one. Only the active theme's files are
// fetched, and the lantern toggle crossfades from one to the other.

const heroRequests = (page: Page): string[] => {
  const urls: string[] = [];
  page.on('request', (r) => {
    if (r.url().includes('/images/hero/')) urls.push(r.url());
  });
  return urls;
};
const isDay = (url: string) => url.includes('/day/');
const loops = (urls: string[]) => [...new Set(urls.filter((u) => /\.(webm|mp4)\?/.test(u)))];

for (const [colorScheme, day] of [['light', true], ['dark', false]] as const) {
  test(`a ${colorScheme} first load fetches only the ${day ? 'day' : 'night'} hero`, async ({ browser }) => {
    const context = await browser.newContext({ colorScheme, viewport: { width: 1440, height: 900 } });
    const page = await context.newPage();
    const urls = heroRequests(page);
    await page.goto('/');

    const video = page.locator('[data-hero-video]');
    await expect(video).toHaveClass(/is-playing/);

    expect(urls.length).toBeGreaterThan(1);
    expect(urls.filter((u) => isDay(u) !== day)).toEqual([]);
    expect(await video.evaluate((v: HTMLVideoElement) => v.currentSrc)).toMatch(day ? /\/hero\/\w+\/day\/wide-\d+\.\w+\?v=/ : /\/hero\/\w+\/wide-\d+\.\w+\?v=/);
    await context.close();
  });
}

test('a stored light choice beats a dark system theme from the first request', async ({ browser }) => {
  const context = await browser.newContext({ colorScheme: 'dark' });
  await context.addInitScript(() => localStorage.setItem('arffornia.theme', 'light'));
  const page = await context.newPage();
  const urls = heroRequests(page);
  await page.goto('/');

  await expect(page.locator('[data-hero-video]')).toHaveClass(/is-playing/);

  expect(urls.filter((u) => !isDay(u))).toEqual([]);
  await context.close();
});

test('the lantern crossfades the hero to the other theme and downloads each loop once', async ({ browser }, testInfo) => {
  const context = await browser.newContext({ colorScheme: 'dark', viewport: { width: 1440, height: 900 } });
  const page = await context.newPage();
  const urls = heroRequests(page);
  await page.goto('/');
  const video = page.locator('[data-hero-video]');
  const still = page.locator('[data-hero-img]');
  const toggle = page.locator('[data-theme-toggle]:visible').first();
  await expect(video).toHaveClass(/is-playing/);

  await toggle.click();
  await expect.poll(() => still.evaluate((img: HTMLImageElement) => img.currentSrc)).toMatch(/\/day\/wide-\d+\.webp\?v=/);
  await expect.poll(() => video.evaluate((v: HTMLVideoElement) => v.currentSrc)).toMatch(/\/day\//);
  await expect(video).toHaveClass(/is-playing/);
  await proof(page, testInfo, 'hero-light-after-toggle');

  await toggle.click();
  await expect.poll(() => video.evaluate((v: HTMLVideoElement) => v.currentSrc)).not.toMatch(/\/day\//);
  await expect(video).toHaveClass(/is-playing/);

  const played = loops(urls);
  expect(played.filter(isDay)).toHaveLength(1);
  expect(played.filter((u) => !isDay(u))).toHaveLength(1);
  await context.close();
});

test('reduced motion in the light theme shows the day still and no loop', async ({ browser }) => {
  const context = await browser.newContext({ colorScheme: 'light', reducedMotion: 'reduce' });
  const page = await context.newPage();
  const urls = heroRequests(page);
  await page.goto('/');

  const still = page.locator('[data-hero-img]');
  await expect(still).toHaveJSProperty('complete', true);

  expect(await still.evaluate((img: HTMLImageElement) => img.currentSrc)).toMatch(/\/day\/wide-\d+\.webp\?v=/);
  expect(loops(urls)).toEqual([]);
  await context.close();
});

test('"another factory" keeps the day loop in the light theme', async ({ browser }) => {
  const context = await browser.newContext({ colorScheme: 'light' });
  const page = await context.newPage();
  await page.goto('/');
  const name = page.locator('[data-hero-name]');
  const before = await name.textContent();

  await page.locator('[data-hero-next]').click();

  await expect(name).not.toHaveText(before!);
  const [img, video] = await page.evaluate(() => [
    document.querySelector<HTMLImageElement>('[data-hero-img]')!.getAttribute('src')!,
    document.querySelector<HTMLVideoElement>('[data-hero-video]')!.getAttribute('src')!,
  ]);
  expect(img).toMatch(/\/day\//);
  expect(video.replace(/\/[^/]+$/, '')).toBe(img.replace(/\/[^/]+$/, ''));
  await context.close();
});
