import { expect, test } from '@playwright/test';

// Branded error pages: an unknown URL is shown in the visitor's language, with the site chrome.

test('an unknown URL shows the French 404 for a visitor who chose French', async ({ context, page, baseURL }) => {
  await context.addCookies([{ name: 'locale', value: 'fr', url: baseURL! }]);

  const response = await page.goto('/nope-xyz');

  expect(response?.status()).toBe(404);
  await expect(page.locator('html')).toHaveAttribute('lang', 'fr');
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Perdu dans les grottes');
  await expect(page.locator('[data-site-header]')).toBeVisible();
  await expect(page.getByRole('link', { name: "Retour à l'accueil" })).toHaveAttribute('href', baseURL!);
});

test('the language switch on a 404 shows the page in English', async ({ context, page, baseURL }) => {
  await context.addCookies([{ name: 'locale', value: 'fr', url: baseURL! }]);
  await page.goto('/nope-xyz');

  await page.locator('.ui-nav__actions .ui-lang button[value="en"]').click();

  await expect(page).toHaveURL(/\/nope-xyz\?locale=en$/);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Lost in the caves');
});
