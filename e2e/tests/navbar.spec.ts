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
      links: [...header.querySelectorAll('.contentContainer a')].filter(visible).map((a) => box(a, a.textContent!.trim())),
      actions: [...header.querySelectorAll('.headerActions > *, .iconContainer, .nav-toggle')].filter(visible).map((el) => box(el, el.className || el.tagName)),
      pageWidth: document.documentElement.scrollWidth,
      viewport: window.innerWidth,
    };
  });
}

const centre = (b: Box) => (b.top + b.bottom) / 2;

for (const role of ['guest', 'user', 'admin'] as Role[]) {
  for (const locale of ['fr', 'en'] as const) {
    for (const width of [1920, 1366, 390]) {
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
        for (const link of links) expect(link.height, `${link.name} on one line`).toBeLessThan(30);
        const firstAction = Math.min(...actions.filter((a) => !/iconContainer|nav-toggle/.test(a.name)).map((a) => a.left));
        for (const link of links) expect(link.right, `${link.name} clear of the buttons`).toBeLessThan(firstAction - 8);
        await expect(page.locator('[data-site-header] a[href="/stages"]')).toHaveCount(0);
        await proof(page.locator('body > header'), testInfo, `03-navbar-after-${role}-${locale}-${width}`);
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
  const links = page.locator('#site-nav a');
  await expect(links).toHaveCount(8);
  for (const link of await links.all()) {
    await expect(link).toBeVisible();
    const box = (await link.boundingBox())!;
    expect(box.x + box.width).toBeLessThanOrEqual(390);
  }
  await proof(page, testInfo, '03-navbar-after-admin-fr-390-menu-open');
});

test('the old stages page sends visitors to the progression tree', async ({ page }) => {
  const response = await page.goto('/stages');

  expect(response?.status()).toBe(200);
  expect(new URL(page.url()).pathname).toBe('/progression');
});
