import { expect, test } from '@playwright/test';

// The graph names items as the game does in the page's language, not from their ids (spec 018).

const pages = { 'in-game': '/embed/progression?locale=fr', public: '/progression?locale=fr' };

for (const [name, url] of Object.entries(pages)) {
  test(`the French ${name} graph shows the French name of an item`, async ({ page }) => {
    await page.setViewportSize({ width: 1600, height: 1000 });
    await page.goto(url);
    await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

    await page.keyboard.press('Control+K');
    await page.keyboard.type('forge à fragmentation');

    await expect(page.getByText('forge à fragmentation', { exact: true }).first()).toBeVisible();
  });
}

test('names that failed to load are asked again when the graph is opened again', async ({ page }) => {
  let refused = false;
  await page.route('**/api/progression/item-names**', (route) => {
    if (refused) return route.continue();
    refused = true;
    return route.fulfill({ status: 503, json: {} });
  });
  await page.goto('/embed/progression?locale=fr');
  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');

  const again = page.waitForResponse((response) => response.url().includes('item-names') && response.ok());
  await page.evaluate(() => window.dispatchEvent(new Event('arffornia:shown')));
  await again;

  // The names redraw the graph a moment after they arrive, which closes a search already open.
  await expect(async () => {
    await page.keyboard.press('Control+K');
    await page.keyboard.type('forge à fragmentation');
    await expect(page.getByText('forge à fragmentation', { exact: true }).first()).toBeVisible({ timeout: 1000 });
  }).toPass();
});

test('the graph still opens when the names cannot be read', async ({ page }) => {
  await page.route('**/api/progression/item-names**', (route) => route.fulfill({ status: 503, json: {} }));

  await page.goto('/embed/progression?locale=fr');

  await expect(page.locator('#progression-root')).toHaveAttribute('data-ready', 'true');
});
