import { expect, test, type Page } from '@playwright/test';
import { proof, signIn, type Role } from './proof';

// Proof screenshots of the direction 6 polish pass: the grouped navbar and its "Server" menu, the 3D player heads,
// the podium light, the progress bars, the home hero copy and the profile stats and team tabs. Every page must fit
// at 390 px, keep its images and log no console error.

const shots: { name: string; path: string; roles: Role[]; part?: string; open?: boolean }[] = [
  { name: 'nav', path: '/mods', roles: ['guest', 'user'], open: true },
  { name: 'home-halls', path: '/', roles: ['guest'], part: '.home-halls' },
  { name: 'home-hero', path: '/', roles: ['guest'], part: '.home-hero__copy' },
  { name: 'profile-next', path: '/profile/E2E_Gold', roles: ['guest', 'user'], part: '[data-profile-next]' },
  { name: 'stats', path: '/progression/E2E_Gold/stats', roles: ['guest', 'user'] },
  { name: 'team', path: '/progression/E2E_Gold/team', roles: ['guest', 'user'] },
];

async function settle(page: Page): Promise<void> {
  await page.evaluate(async () => {
    for (let y = 0; y < document.body.scrollHeight; y += 500) {
      window.scrollTo(0, y);
      await new Promise((resolve) => setTimeout(resolve, 40));
    }
    window.scrollTo(0, 0);
  });
  await page.waitForLoadState('networkidle');
}

for (const theme of ['dark', 'light'] as const) {
  for (const width of [1440, 390]) {
    for (const locale of ['en', 'fr'] as const) {
      test(`polish pass in ${theme} at ${width}px in ${locale}`, async ({ browser, baseURL }, testInfo) => {
        test.setTimeout(180_000);
        for (const role of ['guest', 'user'] as Role[]) {
          const context = await browser.newContext({ colorScheme: theme, reducedMotion: 'reduce', viewport: { width, height: width < 600 ? 844 : 900 } });
          const page = await context.newPage();
          const errors: string[] = [];
          page.on('pageerror', (error) => errors.push(error.message));
          // Item icons come from a bucket that is not part of this repository (scripts/icons/README.md).
          page.on('console', (message) => {
            if (message.type() === 'error' && !message.location().url.includes('/icons/')) errors.push(`${message.text()} ${message.location().url}`);
          });
          await signIn(page, baseURL!, role, locale);

          for (const { name, path, roles, part, open } of shots.filter((shot) => shot.roles.includes(role))) {
            await page.goto(path);
            await settle(page);
            if (open) {
              if (width < 600) await page.locator('[data-nav-toggle]').click();
              await page.locator('.ui-nav__group-btn').click();
            }

            const [scrollWidth, viewport] = await page.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
            expect(scrollWidth, `${path} has no horizontal scroll`).toBeLessThanOrEqual(viewport);
            const broken = await page.evaluate(() =>
              [...document.images]
                .filter((image) => image.checkVisibility() && !image.src.includes('/icons/'))
                .filter((image) => !image.complete || image.naturalWidth === 0)
                .map((image) => image.src),
            );
            expect(broken, `${path}: every visible image loaded`).toEqual([]);
            await proof(part ? page.locator(part).first() : page, testInfo, `${name}-${role}-${locale}-${theme}-${width}`, !part && !open);
          }
          expect(errors, 'no console error').toEqual([]);
          await context.close();
        }
      });
    }
  }
}
