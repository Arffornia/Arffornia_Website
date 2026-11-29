import { expect, test, type Page } from '@playwright/test';
import { proof, signIn, type Role } from './proof';

// Proof screenshots of phase 2 of the redesign (profile, wiki, news, shop, vote, rules, FAQ, legal, and the home
// hero in light) for each role that changes the page, in both languages and themes, at three widths. Every page
// must fit the viewport at 390. With E2E_PROOF_DIR set, the shots are kept and every visible image must have
// loaded; E2E_ICON_HOST (for example https://staging.arffornia.com) serves the item icons, which are not in
// this repository.

const pages: { name: string; path: string; roles: Role[] }[] = [
  { name: 'profile', path: '/profile/E2E_Gold', roles: ['guest', 'user', 'team', 'admin'] },
  { name: 'wiki-smelter', path: '/wiki/multiblocks/smelter', roles: ['guest'] },
  { name: 'wiki-crafter', path: '/wiki/machines/crafter', roles: ['guest'] },
  { name: 'wiki-index', path: '/wiki', roles: ['guest'] },
  { name: 'news', path: '/news', roles: ['guest'] },
  { name: 'news-post', path: '/news/1', roles: ['guest'] },
  { name: 'shop', path: '/shop', roles: ['guest', 'user'] },
  { name: 'vote', path: '/vote', roles: ['guest', 'user'] },
  { name: 'rules', path: '/reglement', roles: ['guest'] },
  { name: 'faq', path: '/faq', roles: ['guest'] },
  { name: 'legal', path: '/legal', roles: ['guest'] },
  { name: 'home', path: '/', roles: ['guest'] },
];

async function routeIcons(page: Page): Promise<void> {
  const host = process.env.E2E_ICON_HOST;
  if (!host) return;
  await page.route('**/icons/**', async (route) => {
    const url = host + new URL(route.request().url()).pathname;
    for (let attempt = 1; ; attempt++) {
      try {
        return await route.fulfill({ response: await page.request.get(url) });
      } catch (error) {
        if (attempt === 3) return route.abort();
        await new Promise((resolve) => setTimeout(resolve, 500 * attempt));
      }
    }
  });
}

for (const theme of ['dark', 'light'] as const) {
  for (const width of [1920, 1440, 390]) {
    for (const locale of ['en', 'fr'] as const) {
      test(`phase 2 pages in ${theme} at ${width}px in ${locale}`, async ({ browser, baseURL }, testInfo) => {
        test.setTimeout(240_000);
        for (const role of ['guest', 'user', 'team', 'admin'] as Role[]) {
          const mine = pages.filter((entry) => entry.roles.includes(role));
          if (mine.length === 0) continue;
          const context = await browser.newContext({ colorScheme: theme, viewport: { width, height: width < 600 ? 844 : 900 } });
          const page = await context.newPage();
          await routeIcons(page);
          await signIn(page, baseURL!, role, locale);

          for (const { name, path } of mine) {
            await page.goto(path);
            await page.evaluate(async () => {
              for (let y = 0; y < document.body.scrollHeight; y += 500) {
                window.scrollTo(0, y);
                await new Promise((resolve) => setTimeout(resolve, 40));
              }
              window.scrollTo(0, 0);
            });
            await page.waitForLoadState('networkidle');

            const [scrollWidth, viewport] = await page.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
            expect(scrollWidth, `${path} has no horizontal scroll`).toBeLessThanOrEqual(viewport);
            if (process.env.E2E_PROOF_DIR) {
              const broken = await page.evaluate(() =>
                [...document.images]
                  .filter((image) => image.checkVisibility() && image.getClientRects().length > 0)
                  .filter((image) => !image.complete || image.naturalWidth === 0)
                  .map((image) => image.src),
              );
              expect(broken, `${path}: every visible image loaded`).toEqual([]);
            }
            await proof(page, testInfo, `${name}-${role}-${locale}-${theme}-${width}`, true);
          }
          await context.close();
        }
      });
    }
  }
}
