import { readFileSync } from 'node:fs';
import { expect, test, type Page } from '@playwright/test';
import { proof, signIn } from './proof';

// Proof screenshots of the admin pages (direction 6) in both languages and themes at three widths, logged in as
// the seeded admin. Every page must fit the viewport, down to 390. With E2E_PROOF_DIR set, the shots are kept.
// The player statistics pages are included because they share their stylesheet with the admin one.
// The editor shots import the viewer fixture into the admin draft and discard it afterwards, so the editor
// journeys (progression-editor.spec.ts) still start from the seed.

const pages: { name: string; path: string }[] = [
  { name: 'dashboard', path: '/admin' },
  { name: 'launcher-images', path: '/admin/launcherImages' },
  { name: 'news', path: '/admin/news' },
  { name: 'news-new', path: '/admin/news/create' },
  { name: 'news-edit', path: '/admin/news/1/edit' },
  { name: 'shop', path: '/admin/shop' },
  { name: 'shop-edit', path: '/admin/shop/1/edit' },
  { name: 'progression-stats', path: '/admin/progression/stats' },
  { name: 'progression-editor', path: '/admin/progression' },
  { name: 'tutorial-funnel', path: '/admin/tutorials' },
  // The player statistics pages share progression-stats.css with the admin one.
  { name: 'player-stats', path: '/progression/E2E_Gold/stats' },
  { name: 'player-team', path: '/progression/E2E_Gold/team' },
];

async function fitsViewport(page: Page, path: string) {
  const [scrollWidth, viewport] = await page.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
  expect.soft(scrollWidth, `${path} has no horizontal scroll`).toBeLessThanOrEqual(viewport);
}

async function editorReady(page: Page) {
  await expect(page.locator('#progression-editor')).toHaveAttribute('data-ready', 'true');
}

async function importFixture(page: Page) {
  const before = Number(await page.locator('[data-revision]').first().getAttribute('data-revision'));
  const fixture = readFileSync(new URL('../../public/progression-fixture/model.json', import.meta.url));
  await page.locator('[data-import]').setInputFiles({ name: 'model.json', mimeType: 'application/json', buffer: fixture });
  await expect(page.locator('.pe-canvas')).toHaveAttribute('data-revision', String(before + 1));
  await expect(page.locator('.arf-pg__node').first()).toBeVisible();
}

for (const theme of ['dark', 'light'] as const) {
  for (const width of [1440, 1024, 390]) {
    for (const locale of ['en', 'fr'] as const) {
      test(`admin pages in ${theme} at ${width}px in ${locale}`, async ({ browser, baseURL }, testInfo) => {
        test.setTimeout(180_000);
        const context = await browser.newContext({ colorScheme: theme, viewport: { width, height: width < 600 ? 844 : 900 } });
        const page = await context.newPage();
        await signIn(page, baseURL!, 'admin', locale);

        for (const { name, path } of pages) {
          const response = await page.goto(path);
          expect(response?.status(), path).toBe(200);
          if (path === '/admin/progression') await editorReady(page);
          await page.waitForLoadState('networkidle');
          await fitsViewport(page, path);
          await proof(page, testInfo, `${name}-${locale}-${theme}-${width}`, true);
        }
        await context.close();
      });
    }
  }
}

for (const theme of ['dark', 'light'] as const) {
  for (const locale of ['en', 'fr'] as const) {
    test(`admin forms show validation errors in ${theme} in ${locale}`, async ({ browser, baseURL }, testInfo) => {
      const context = await browser.newContext({ colorScheme: theme, viewport: { width: 1440, height: 900 } });
      const page = await context.newPage();
      await signIn(page, baseURL!, 'admin', locale);

      await page.goto('/admin/news/create');
      await page.locator('form[action$="/admin/news"] button[type="submit"]').click();
      await expect(page).toHaveURL(/\/admin\/news\/create$/);
      await page.waitForLoadState('networkidle');
      await proof(page, testInfo, `news-errors-${locale}-${theme}-1440`, true);

      await page.goto('/admin/launcherImages');
      await page.locator('form[action$="/admin/launcherImages"] [type="submit"]').last().click();
      await page.waitForLoadState('networkidle');
      await proof(page, testInfo, `launcher-errors-${locale}-${theme}-1440`, true);
      await context.close();
    });

    test(`progression editor with a graph and its panels in ${theme} in ${locale}`, async ({ browser, baseURL }, testInfo) => {
      test.setTimeout(120_000);
      const context = await browser.newContext({ colorScheme: theme, viewport: { width: 1440, height: 900 } });
      const page = await context.newPage();
      page.on('dialog', (dialog) => dialog.accept());
      await signIn(page, baseURL!, 'admin', locale);
      await page.goto('/admin/progression');
      await editorReady(page);
      await importFixture(page);

      try {
        await page.locator('[data-action="fit"]').click();
        await proof(page, testInfo, `editor-graph-${locale}-${theme}-1440`);

        await page.locator('.arf-pg__node').first().click();
        await expect(page.locator('.pe-panel')).toHaveAttribute('data-view', 'milestone');
        await page.locator('[data-action="add-unlock"]').click();
        await proof(page, testInfo, `editor-milestone-${locale}-${theme}-1440`);

        await page.locator('[data-action="add-graph"]').click();
        await expect(page.locator('form[data-form="graph"]')).toBeVisible();
        await proof(page, testInfo, `editor-graph-form-${locale}-${theme}-1440`);

        await page.locator('[data-action="review"]').click();
        await expect(page.locator('.pe-panel [data-section="publish"] form, .pe-panel [data-section="publish"] p')).not.toHaveCount(0);
        await page.waitForLoadState('networkidle');
        await proof(page, testInfo, `editor-review-${locale}-${theme}-1440`);

        await page.locator('[data-action="history"]').click();
        await expect(page.locator('[data-list="history"] li[data-type]').first()).toBeVisible();
        await proof(page, testInfo, `editor-history-${locale}-${theme}-1440`);

        await page.locator('button[data-mode="add"]').click();
        await page.locator('.arf-pg__canvas').click({ position: { x: 300, y: 14 } });
        await expect(page.locator('form[data-form="new-milestone"]')).toBeVisible();
        await proof(page, testInfo, `editor-new-milestone-${locale}-${theme}-1440`);

        await page.setViewportSize({ width: 1024, height: 900 });
        await proof(page, testInfo, `editor-new-milestone-${locale}-${theme}-1024`, true);
        await page.setViewportSize({ width: 390, height: 844 });
        await fitsViewport(page, '/admin/progression with a graph');
        await proof(page, testInfo, `editor-new-milestone-${locale}-${theme}-390`, true);
      } finally {
        await page.locator('[data-action="discard"]').click();
        await expect(page.locator('.arf-pg__node')).toHaveCount(0);
        await context.close();
      }
    });
  }
}
