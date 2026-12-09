import { expect, test } from '@playwright/test';

// The guide's structure widget: one layer at a time, its bill of materials, and the exploded view.

test('the layer buttons switch the grid, the materials and the lit layer', async ({ page, baseURL }) => {
  await page.context().addCookies([{ name: 'locale', value: 'en', url: baseURL! }]);
  await page.goto('/wiki/multiblocks/smelter');
  const scene = page.locator('.wiki-scene').first();

  await expect(scene.locator('.wiki-scene__bom:visible')).toContainText('Machine Casing');
  await scene.locator('.wiki-scene__btn', { hasText: '2' }).click();
  await expect(scene.locator('.wiki-scene__bom:visible')).toContainText('Smelter Controller');
  await expect(scene.locator('.wiki-scene__grid:visible')).toHaveCount(1);
  await expect(scene.locator('.wiki-iso__block[data-layer="1"]').first()).toHaveCSS('opacity', '1');
  await expect(scene.locator('.wiki-iso__block[data-layer="0"]').first()).not.toHaveCSS('opacity', '1');
});

test('the sidebar marks the current page and the page lists its sections', async ({ page }) => {
  await page.goto('/wiki/multiblocks/smelter');
  await expect(page.locator('.wiki-side a[aria-current="page"]')).toHaveAttribute('href', /\/wiki\/multiblocks\/smelter$/);
  await expect(page.locator('.wiki-toc a').first()).toHaveAttribute('href', /^#/);
});
