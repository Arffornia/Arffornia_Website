import { expect, test } from '@playwright/test';
import { measureContrast, type TextRun } from './contrast';
import { signIn, type Role } from './proof';

// Every text of every main page is readable (WCAG AA) on what is painted behind it, in both themes.

const pages: { path: string; role?: Role }[] = [
  { path: '/' },
  { path: '/mods' },
  { path: '/news' },
  { path: '/news/1' },
  { path: '/shop' },
  { path: '/shop/arffs', role: 'user' },
  { path: '/vote', role: 'user' },
  { path: '/faq' },
  { path: '/reglement' },
  { path: '/legal' },
  { path: '/badges' },
  { path: '/badges/scoreboard' },
  { path: '/wiki' },
  { path: '/progression' },
  { path: '/progression/E2E_Gold/stats' },
  { path: '/profile/E2E_Gold', role: 'user' },
  { path: '/no-such-page' },
  { path: '/admin', role: 'admin' },
  { path: '/admin/news', role: 'admin' },
  { path: '/admin/news/create', role: 'admin' },
  { path: '/admin/achievements', role: 'admin' },
  { path: '/admin/tutorials', role: 'admin' },
];

// Older than this test, dark theme only: the dim grey (3.9 to 4.5) and the white button of the graph notice.
// Fix one and delete its line. Never add a line.
const knownDark = (run: TextRun): boolean => (run.ink === '#8f7d8a' && run.ratio >= 3.85) || (run.element.includes('arf-pg__notice-action') && run.ratio >= 2.7);

for (const theme of ['light', 'dark'] as const) {
  test.describe(`${theme} theme`, () => {
    test.use({ colorScheme: theme, contextOptions: { reducedMotion: 'reduce' }, viewport: { width: 1440, height: 900 } });

    for (const { path, role } of pages) {
      test(`every text of ${path} is readable`, async ({ page, baseURL }) => {
        await signIn(page, baseURL!, role ?? 'guest', 'fr');
        await page.goto(path);
        await expect(page.locator('html')).toHaveAttribute('data-theme', theme);
        await page.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
        await page.evaluate(() => document.fonts.ready.then(() => undefined));

        const runs = await measureContrast(page);

        expect(runs.length).toBeGreaterThan(10);
        const unreadable = runs.filter((run) => run.ratio < run.need && !(theme === 'dark' && knownDark(run)));
        expect(unreadable.map((run) => `${run.ratio.toFixed(2)} < ${run.need}  ${run.ink} on ${run.paper}  "${run.text}"  ${run.element}`)).toEqual([]);
      });
    }
  });
}
