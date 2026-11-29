import { expect, test } from '@playwright/test';
import { proof } from './proof';

// /mods: search and tag filters over the tagged mods of the pack (resources/data/mods.json).

test('a tag chip keeps only the mods that carry it', async ({ page }, testInfo) => {
  await page.goto('/mods');
  const cards = page.locator('[data-mod]:visible');
  const total = await cards.count();

  await page.locator('[data-mods-tag="magic"]').click();

  await expect(page.locator('[data-mods-tag="magic"]')).toHaveAttribute('aria-pressed', 'true');
  const shown = await cards.count();
  expect(shown).toBeGreaterThan(0);
  expect(shown).toBeLessThan(total);
  for (const tags of await cards.evaluateAll((els) => els.map((el) => (el as HTMLElement).dataset.tags!))) expect(tags.split(' ')).toContain('magic');
  await expect(page).toHaveURL(/[?&]tag=magic/);
  await proof(page, testInfo, 'mods-filter-magic');
});

test('the search box narrows by name and description, across accents', async ({ page, baseURL }) => {
  await page.context().addCookies([{ name: 'locale', value: 'fr', url: baseURL! }]);
  await page.goto('/mods');

  await page.locator('[data-mods-search]').fill('cinetiques');

  await expect(page.locator('[data-mod]:visible')).toHaveCount(1);
  await expect(page.locator('#mod-create')).toBeVisible();
});

test('search and tag combine, and an empty result says so', async ({ page }) => {
  await page.goto('/mods');

  await page.locator('[data-mods-tag="food"]').click();
  await page.locator('[data-mods-search]').fill('reactor');

  await expect(page.locator('[data-mod]:visible')).toHaveCount(0);
  await expect(page.locator('[data-mods-empty]')).toBeVisible();

  await page.locator('[data-mods-tag=""]').click();
  await expect(page.locator('[data-mod]:visible')).toHaveCount(1);
});

test('the filters come back from the URL', async ({ page }) => {
  await page.goto('/mods?tag=storage&q=ae2');

  await expect(page.locator('[data-mods-tag="storage"]')).toHaveAttribute('aria-pressed', 'true');
  await expect(page.locator('[data-mods-search]')).toHaveValue('ae2');
  for (const card of await page.locator('[data-mod]:visible').all()) await expect(card).toHaveAttribute('data-tags', /storage/);
});

test('the untagged pack mods can be listed', async ({ page }) => {
  await page.goto('/mods');

  await page.locator('.mods__others summary').click();

  await expect(page.locator('.mods__others li').first()).toBeVisible();
});
