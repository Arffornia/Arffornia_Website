import { expect, test, type Page } from '@playwright/test';
import { measureContrast, type TextRun } from './contrast';
import { signIn, type Role } from './proof';

// Every text of every main page is readable (WCAG AA) on what is painted behind it, in both themes.

const pages: { path: string; role?: Role; status?: number }[] = [
  { path: '/mods' },
  { path: '/news' },
  { path: '/news/1' },
  { path: '/shop' },
  { path: '/shop/1' },
  { path: '/vote', role: 'user' },
  { path: '/faq' },
  { path: '/reglement' },
  { path: '/legal' },
  { path: '/privacy' },
  { path: '/terms' },
  { path: '/badges' },
  { path: '/badges/scoreboard' },
  { path: '/wiki' },
  { path: '/progression' },
  { path: '/progression/E2E_Gold' },
  { path: '/progression/E2E_Gold/stats' },
  { path: '/progression/E2E_Gold/team', role: 'user' },
  { path: '/profile/E2E_Gold', role: 'user' },
  { path: '/reports', role: 'user' },
  { path: '/wardrobe', role: 'user' },
  { path: '/no-such-page', status: 404 },
  { path: '/admin', role: 'admin' },
  { path: '/admin/journal', role: 'admin' },
  { path: '/admin/news', role: 'admin' },
  { path: '/admin/news/create', role: 'admin' },
  { path: '/admin/achievements', role: 'admin' },
  { path: '/admin/tutorials', role: 'admin' },
  { path: '/admin/news/1/edit', role: 'admin' },
  { path: '/admin/news/1/delete', role: 'admin' },
  { path: '/admin/shop', role: 'admin' },
  { path: '/admin/shop/1/edit', role: 'admin' },
  { path: '/admin/progression', role: 'admin' },
  { path: '/admin/progression/stats', role: 'admin' },
  { path: '/admin/launcherImages', role: 'admin' },
  { path: '/admin/crash-reports', role: 'admin' },
  { path: '/admin/crash-reports/1', role: 'admin' },
  { path: '/admin/problem-reports', role: 'admin' },
  { path: '/admin/problem-reports/1', role: 'admin' },
];

// Older than this test, dark theme only: dim greys, the white button of the graph notice, the faded names of locked
// milestones, and white figures on the brightest orange bar. Fix one and delete its line. Never add a line for a new text.
const knownDark = ({ element, ink, ratio }: TextRun): boolean =>
  (ink === '#8f7d8a' && ratio >= 3.85) ||
  (ink === '#7d6e93' && ratio >= 3.45) ||
  (ink === '#757575' && ratio >= 3.8) ||
  (element.includes('arf-pg__notice-action') && ratio >= 2.7) ||
  (element.endsWith('(locked)') && ratio >= 2.25) ||
  (element.includes('ps-stack__part') && ink === '#ffffff' && ratio >= 2.7);

const screens = [
  { theme: 'light', width: 1440 },
  { theme: 'light', width: 390 },
  { theme: 'dark', width: 1440 },
] as const;

async function unreadableTexts(page: Page, theme: 'light' | 'dark', within?: string): Promise<string[]> {
  const runs = await measureContrast(page, within);
  expect(runs.length).toBeGreaterThan(within ? 3 : 10);
  return runs
    .filter((run) => run.ratio < run.need && !(theme === 'dark' && knownDark(run)))
    .map((run) => `${run.ratio.toFixed(2)} < ${run.need}  ${run.ink} on ${run.paper}  "${run.text}"  ${run.element}`);
}

for (const { theme, width } of screens) {
  test.describe(`${theme} theme, ${width}px`, () => {
    test.use({ colorScheme: theme, contextOptions: { reducedMotion: 'reduce' }, viewport: { width, height: 900 } });

    for (const { path, role, status } of pages) {
      test(`every text of ${path} is readable`, async ({ page, baseURL }) => {
        await signIn(page, baseURL!, role ?? 'guest', 'fr');
        const answer = await page.goto(path);
        expect(answer?.status()).toBe(status ?? 200);
        expect(new URL(page.url()).pathname).toBe(path);
        await expect(page.locator('html')).toHaveAttribute('data-theme', theme);
        await page.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
        await page.evaluate(() => document.fonts.ready.then(() => undefined));

        expect(await unreadableTexts(page, theme)).toEqual([]);
      });
    }

    for (const state of ['done', 'available']) {
      test(`the panel of a milestone that is ${state} is readable`, async ({ page, baseURL }) => {
        await signIn(page, baseURL!, 'guest', 'fr');
        await page.goto('/progression/E2E_Gold');
        await page.locator(`.arf-pg__node.is-${state}`).first().press('Enter');
        await expect(page.locator(`.arf-pg__state.is-${state}`)).toBeVisible();
        await page.waitForTimeout(400);

        expect(await unreadableTexts(page, theme, '.arf-pg__panel')).toEqual([]);
      });
    }

    test('the search of the graph is readable', async ({ page, baseURL }) => {
      await signIn(page, baseURL!, 'guest', 'fr');
      await page.goto('/progression/E2E_Gold');
      await expect(page.locator('.arf-pg__node').first()).toBeAttached();
      await page.keyboard.press('Control+k');
      await expect(page.locator('.arf-pg__result.is-cursor')).toBeVisible();

      expect(await unreadableTexts(page, theme, '.arf-pg__palette')).toEqual([]);
    });

    for (const scene of ['line', 'beehive', 'kiln']) {
      test(`every text of the home page is readable over the ${scene} scene`, async ({ page, baseURL }) => {
        await signIn(page, baseURL!, 'guest', 'fr');
        await page.goto('/');
        await expect(page.locator('html')).toHaveAttribute('data-theme', theme);
        const picture = page.locator('[data-hero-img]');
        // The page opens on a random scene.
        for (let i = 0; i < 3 && !(await picture.getAttribute('src'))?.includes(`/${scene}/`); i++) {
          await page.locator('[data-hero-next]').click();
          await page.waitForTimeout(600);
        }
        await expect(picture).toHaveAttribute('src', new RegExp(`/${scene}/`));
        await page.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});

        expect(await unreadableTexts(page, theme)).toEqual([]);
      });
    }
  });
}
