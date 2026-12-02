import { expect, test, type Page } from '@playwright/test';
import { proof, signIn, type Role } from './proof';

// Staging, 29 Nov 2026: with the admin link the header links wrapped onto two lines, sat higher than the
// buttons and pushed the avatar off screen; on phones the links ran off the page. "Stages" was still listed
// next to "Progression".

type Box = { name: string; top: number; bottom: number; left: number; right: number; height: number };

async function headerBoxes(page: Page) {
  return page.evaluate(() => {
    const box = (el: Element, name: string) => {
      const r = el.getBoundingClientRect();
      return { name, top: r.top, bottom: r.bottom, left: r.left, right: r.right, height: r.height };
    };
    const header = document.querySelector('[data-site-header]')!;
    const visible = (el: Element) => el.getBoundingClientRect().width > 0 && getComputedStyle(el).display !== 'none';
    return {
      header: box(header, 'header'),
      links: [...header.querySelectorAll('.ui-nav__links a')].filter(visible).map((a) => box(a, a.textContent!.trim())),
      actions: [...header.querySelectorAll('.ui-nav__actions > *, .ui-brand')].filter(visible).map((el) => box(el, el.className || el.tagName)),
      pageWidth: document.documentElement.scrollWidth,
      viewport: window.innerWidth,
    };
  });
}

const centre = (b: Box) => (b.top + b.bottom) / 2;

for (const role of ['guest', 'user', 'admin'] as Role[]) {
  for (const locale of ['fr', 'en'] as const) {
    for (const width of [1920, 1440, 1366, 390]) {
      test(`header fits and lines up for ${role} in ${locale} at ${width}px`, async ({ page, baseURL }, testInfo) => {
        await page.setViewportSize({ width, height: width < 600 ? 844 : 900 });
        await signIn(page, baseURL!, role, locale);
        await page.goto('/progression');

        const { header, links, actions, pageWidth, viewport } = await headerBoxes(page);

        expect(pageWidth, 'no horizontal scroll').toBeLessThanOrEqual(viewport);
        for (const item of [...links, ...actions]) {
          expect(item.right, `${item.name} inside the viewport`).toBeLessThanOrEqual(viewport);
          expect(Math.abs(centre(item) - centre(header)), `${item.name} centred in the header`).toBeLessThanOrEqual(6);
        }
        for (const link of links) expect(link.height, `${link.name} on one line`).toBeLessThan(44);
        const firstAction = Math.min(...actions.filter((a) => !/ui-brand|ui-nav__burger/.test(a.name)).map((a) => a.left));
        for (const link of links) expect(link.right, `${link.name} clear of the buttons`).toBeLessThan(firstAction - 8);
        await expect(page.locator('[data-site-header] a[href="/stages"]')).toHaveCount(0);
        await proof(page.locator('body > header'), testInfo, `navbar-${role}-${locale}-${width}`);
      });
    }
  }
}

test('the phone menu opens every link inside the screen', async ({ page, baseURL }, testInfo) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await signIn(page, baseURL!, 'admin', 'fr');
  await page.goto('/');

  await expect(page.locator('#site-nav')).toBeHidden();
  await page.locator('[data-nav-toggle]').click();

  await expect(page.locator('[data-nav-toggle]')).toHaveAttribute('aria-expanded', 'true');
  await page.locator('#site-nav .ui-nav__group-btn').click();
  const links = page.locator('#site-nav a');
  await expect(links).toHaveCount(10);
  for (const link of await links.all()) {
    await expect(link).toBeVisible();
    const box = (await link.boundingBox())!;
    expect(box.x + box.width).toBeLessThanOrEqual(390);
  }
  await proof(page, testInfo, 'navbar-admin-fr-390-menu-open');
});

test('the old stages page sends visitors to the progression tree', async ({ page }) => {
  const response = await page.goto('/stages');

  expect(response?.status()).toBe(200);
  expect(new URL(page.url()).pathname).toBe('/progression');
});

test('a guest on a phone finds the login in the menu', async ({ page, baseURL }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await signIn(page, baseURL!, 'guest', 'en');
  await page.goto('/mods');

  await page.locator('[data-nav-toggle]').click();

  await expect(page.locator('#site-nav a[href$="/login"]')).toBeVisible();
});

test('the language buttons switch the site language', async ({ page, baseURL }) => {
  await signIn(page, baseURL!, 'guest', 'en');
  await page.goto('/mods');

  await page.locator('.ui-nav__actions .ui-lang button[value="fr"]').click();

  await expect(page.locator('html')).toHaveAttribute('lang', 'fr');
  await expect(page.locator('.ui-nav__actions .ui-lang button[value="fr"]')).toHaveAttribute('aria-pressed', 'true');
});

test('the Server menu opens with the keyboard, walks its links and closes on Escape', async ({ page, baseURL }, testInfo) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await signIn(page, baseURL!, 'guest', 'en');
  await page.goto('/mods');
  const button = page.locator('.ui-nav__group-btn');
  const menu = page.locator('#nav-server');

  await button.focus();
  await page.keyboard.press('Enter');

  await expect(button).toHaveAttribute('aria-expanded', 'true');
  await expect(menu).toBeVisible();
  await expect(button).toHaveAttribute('data-current', '');
  await page.keyboard.press('Tab');
  await expect(menu.locator('a').first()).toBeFocused();
  await proof(page.locator('body > header'), testInfo, 'navbar-server-menu-keyboard');
  await page.keyboard.press('Escape');
  await expect(menu).toBeHidden();
  await expect(button).toBeFocused();
  await expect(button).toHaveAttribute('aria-expanded', 'false');
});

test('the arrow keys walk the Server menu tiles and wrap around', async ({ page, baseURL }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await signIn(page, baseURL!, 'guest', 'en');
  await page.goto('/');
  const tiles = page.locator('#nav-server .ui-nav__tile');

  await page.locator('.ui-nav__group-btn').focus();
  await page.keyboard.press('ArrowDown');
  await expect(tiles.first()).toBeFocused();
  await page.keyboard.press('ArrowUp');

  await expect(tiles.last()).toBeFocused();
});

test('the Server menu opens on hover, stays open on click and closes from outside', async ({ page, baseURL }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await signIn(page, baseURL!, 'guest', 'fr');
  await page.goto('/');
  const button = page.locator('.ui-nav__group-btn');
  const menu = page.locator('#nav-server');

  await button.hover();
  await expect(menu).toBeVisible();
  await button.click();
  await page.mouse.move(700, 600);
  await page.waitForTimeout(300);
  await expect(menu).toBeVisible();

  await page.mouse.click(700, 600);

  await expect(menu).toBeHidden();
  await expect(menu.locator('a')).toHaveText([/Actualités|News/, /Mods/, /Badges/, /Règlement/, /Carte/]);
});

test('leaving the Server menu with the mouse closes it when the hover opened it', async ({ page, baseURL }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await signIn(page, baseURL!, 'guest', 'en');
  await page.goto('/');

  await page.locator('.ui-nav__group-btn').hover();
  await page.mouse.move(700, 600);

  await expect(page.locator('#nav-server')).toBeHidden();
});

test('the signed-in player reaches their profile through their own 3D head', async ({ page, baseURL }) => {
  await signIn(page, baseURL!, 'user', 'en');
  await page.goto('/mods');
  const me = page.getByRole('link', { name: 'My profile (E2E_Gold)' });

  await expect(me.locator('.ui-mc--head')).toHaveAttribute('data-mc-skin', 'https://minotar.net/skin/00000000000000000000000000000001');
  await me.click();

  await expect(page).toHaveURL(/\/profile/);
});

test('on a phone, the menu opens the Server group when the current page is in it', async ({ page, baseURL }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await signIn(page, baseURL!, 'guest', 'en');
  await page.goto('/mods');

  await page.locator('[data-nav-toggle]').click();

  await expect(page.locator('#nav-server a[aria-current="page"]')).toBeVisible();
});
