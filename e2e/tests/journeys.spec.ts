import { mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test, type Page } from '@playwright/test';
import { signIn, type Role } from './proof';

// Visitor, player and admin walk the main pages in both languages at a laptop and a phone width: no uncaught
// script error, nothing running off the screen, the header on one line, and a full-page screenshot kept for review
// (E2E_SMOKE_DIR, uploaded by CI as the visual-smoke artifact).

const publicPages = [
  '/', '/news', '/news/1', '/wiki', '/wiki/components/stage-1', '/progression', '/progression/E2E_Gold',
  '/profile/E2E_Gold', '/badges', '/badges/scoreboard', '/badges/arffornia:goal_getter', '/shop', '/mods',
  '/vote', '/faq', '/reglement', '/legal',
];
const adminPages = [
  '/admin', '/admin/news', '/admin/shop', '/admin/crash-reports', '/admin/crash-reports/1', '/admin/problem-reports', '/admin/problem-reports/1', '/admin/achievements',
  '/admin/progression', '/admin/launcherImages',
];
const widths = [1280, 400];

const skin = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAEAAAABACAYAAACqaXHeAAAAlUlEQVR4nO3QsQ0AMAjAME7n83KGh2bwHmV29/1sdIDWAB2gNUAHaA3QAVoDdIDWAB2gNUAHaA3QAVoDdIDWAB2gNUAHaA3QAVoDdIDWAB2gNUAHaA3QAVoDdIDWAB2gNUAHaA3QAVoDdIDWAB2gNUAHaA3QAVoDdIDWAB2gNUAHaA3QAVoDdIDWAB2gNUAHaA3QAdoBiNPySh0y4VMAAAAASUVORK5CYII=', 'base64');

// Skins come from minotar.net: a hundred page loads would get this run rate-limited and break the later specs that check every image.
async function stubExternalImages(page: Page, baseURL: string) {
  await page.route((url) => url.origin !== new URL(baseURL).origin, (route) =>
    route.request().resourceType() === 'image' ? route.fulfill({ contentType: 'image/png', body: skin }) : route.continue());
}

async function expectFitsTheScreen(page: Page, path: string) {
  const fit = await page.evaluate(() => {
    const header = document.querySelector('[data-site-header]');
    const visible = (el: Element) => el.getBoundingClientRect().width > 0 && getComputedStyle(el).display !== 'none';
    const inHeader = header ? [...header.querySelectorAll('.ui-nav__links a, .ui-nav__actions > *, .ui-brand')].filter(visible) : [];
    return {
      overflow: document.documentElement.scrollWidth - window.innerWidth,
      header: !!header,
      outside: inHeader.filter((el) => el.getBoundingClientRect().right > window.innerWidth + 0.5).map((el) => el.className || el.tagName),
      wrapped: inHeader.filter((el) => el.matches('.ui-nav__links a') && el.getBoundingClientRect().height >= 44).map((el) => el.textContent!.trim()),
    };
  });
  expect(fit.header, `${path} has the site header`).toBe(true);
  expect(fit.overflow, `${path} scrolls sideways by`).toBeLessThanOrEqual(0);
  expect(fit.outside, `${path} header items outside the screen`).toEqual([]);
  expect(fit.wrapped, `${path} header links wrapped on two lines`).toEqual([]);
}

async function keepScreenshot(page: Page, name: string) {
  const dir = process.env.E2E_SMOKE_DIR;
  if (!dir) return;
  mkdirSync(dir, { recursive: true });
  await page.evaluate(() => document.fonts.ready);
  await page.screenshot({ path: join(dir, `${name}.png`), fullPage: true, animations: 'disabled' });
}

const slug = (path: string) => (path === '/' ? 'home' : path.slice(1).replace(/[/:]/g, '-'));

for (const [role, pages] of [['guest', publicPages], ['user', [...publicPages, '/wardrobe']], ['admin', [...publicPages, ...adminPages]]] as [Role, string[]][]) {
  for (const locale of ['fr', 'en'] as const) {
    for (const width of widths) {
      test(`${role} walks ${pages.length} pages in ${locale} at ${width}px`, async ({ page, baseURL }) => {
        test.slow();
        const errors: string[] = [];
        page.on('pageerror', (error) => errors.push(error.message));
        await page.setViewportSize({ width, height: width < 600 ? 844 : 800 });
        await stubExternalImages(page, baseURL!);
        await signIn(page, baseURL!, role, locale);

        for (const path of pages) {
          const response = await page.goto(path, { waitUntil: 'load' });
          expect(response?.status(), `${path} status`).toBe(200);
          await expectFitsTheScreen(page, path);
          await keepScreenshot(page, `${role}-${locale}-${width}-${slug(path)}`);
        }
        expect(errors, 'uncaught script errors').toEqual([]);
      });
    }
  }
}

test('a signed-in player who is not an admin is turned away from the admin panel', async ({ page, baseURL }) => {
  await signIn(page, baseURL!, 'user', 'en');

  const response = await page.goto('/admin');

  expect(response?.status()).toBe(403);
  await expect(page.locator('[data-site-header]')).toBeVisible();
});

for (const locale of ['fr', 'en'] as const) {
  test(`a server failure shows the branded ${locale} page without internals`, async ({ page, baseURL }) => {
    await signIn(page, baseURL!, 'guest', locale);

    const response = await page.goto('/_e2e/boom');

    expect(response?.status()).toBe(500);
    await expect(page.locator('html')).toHaveAttribute('lang', locale);
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    await expect(page.locator('body')).not.toContainText('E2E secret failure detail');
    await expect(page.locator('body')).not.toContainText('RuntimeException');
    await keepScreenshot(page, `error-500-${locale}`);
  });
}

test('switching language on the home page translates it and the choice follows to the next pages', async ({ page, baseURL }) => {
  await signIn(page, baseURL!, 'guest', 'fr');
  await page.goto('/news');
  await expect(page.locator('html')).toHaveAttribute('lang', 'fr');
  await expect(page.getByText("Titre de l'actualité E2E")).toBeVisible();

  await page.locator('.ui-nav__actions .ui-lang button[value="en"]').click();

  await expect(page.locator('html')).toHaveAttribute('lang', 'en');
  await expect(page.getByText('E2E news title')).toBeVisible();
  await page.goto('/shop');
  await expect(page.locator('html')).toHaveAttribute('lang', 'en');
  await expect(page.locator('.item-title', { hasText: 'E2E Team cake' }).first()).toBeVisible();
});

test('a news card opens its post in the visitor language', async ({ page, baseURL }) => {
  await signIn(page, baseURL!, 'guest', 'fr');
  await page.goto('/news');

  await page.getByText('Le retour des coffres de série').first().click();

  await expect(page).toHaveURL(/\/news\/\d+$/);
  await expect(page.getByText('Passe chaque jour pour gagner une clé.')).toBeVisible();
  await expect(page.getByText('Drop by every day for a key.')).toHaveCount(0);
});

test('a guide page names the items in the visitor language', async ({ page, baseURL }) => {
  await signIn(page, baseURL!, 'guest', 'fr');
  await page.goto('/wiki/multiblocks/smelter');
  await expect(page.locator('main')).toContainText('Contrôleur de fonderie');
  await expect(page.locator('main')).not.toContainText('Smelter Controller');

  await page.locator('.ui-nav__actions .ui-lang button[value="en"]').click();

  await expect(page).toHaveURL(/\/wiki\/multiblocks\/smelter/);
  await expect(page.locator('main')).toContainText('Smelter Controller');
  await expect(page.locator('main')).not.toContainText('Contrôleur de fonderie');
});

test('a double click on Buy sends one purchase', async ({ page, baseURL }) => {
  await signIn(page, baseURL!, 'guest', 'en');
  let purchases = 0;
  await page.route('**/shop/buy/*', (route) => {
    purchases++;
    return route.fulfill({ json: { success: false, message: 'stopped by the test' } });
  });
  await page.goto('/_e2e/login/E2E_Gold');
  await page.goto('/shop');
  await expect(page.locator('#details-price')).toHaveText('100 coins');

  await page.locator('#buy-button').dblclick();

  await expect(page.getByText('stopped by the test')).toBeVisible();
  expect(purchases).toBe(1);
});

test('cosmetics the game does not draw yet are shown without a way to buy them', async ({ page, baseURL }) => {
  await signIn(page, baseURL!, 'user', 'fr');
  await page.goto('/shop');

  const cosmetics = page.locator('[data-shop-cosmetics] [data-cosmetic]');
  await expect(cosmetics.filter({ hasText: 'Casque de chantier' })).toContainText('600 coins');
  await expect(cosmetics.filter({ hasText: 'Bientôt' })).toHaveCount(await cosmetics.count());
  await expect(page.locator('[data-shop-cosmetics]').getByRole('button')).toHaveCount(0);
});
