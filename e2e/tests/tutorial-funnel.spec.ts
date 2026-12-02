import { expect, test } from '@playwright/test';
import { proof, signIn } from './proof';

// Tutorial funnel of the admin statistics (spec 023 Telemetry), on the fixture events of TutorialFunnelFixtureSeeder:
// twenty players on version 2 of arffornia:new_player, six finish. Admin only.

const steps = ['pick_goal', 'place_generator', 'first_power', 'craft_plate', 'deliver'];

for (const locale of ['en', 'fr'] as const) {
  test(`the funnel shows one row per step with the players who got there in ${locale}`, async ({ page, baseURL }, testInfo) => {
    await signIn(page, baseURL!, 'admin', locale);
    await page.goto('/admin/tutorials');

    await expect(page.locator('[data-stat="started"]')).toHaveText('20');
    await expect(page.locator('[data-stat="completed"]')).toHaveText('6');
    await expect(page.locator('[data-section="steps"] tbody tr')).toHaveCount(steps.length);
    await expect(page.locator('[data-section="steps"] tbody tr').first().locator('[data-col="reached"]')).toHaveText('20');
    await expect(page.locator('[data-step="first_power"] [data-col="quit"]')).toHaveText('6');
    await expect(page.locator('[data-step="first_power"]')).toHaveClass(/tf-worst/);
    await expect(page.locator('h1')).toHaveText(locale === 'fr' ? 'Entonnoir des tutoriels' : 'Tutorial funnel');
    await proof(page, testInfo, `funnel-${locale}-1440`, true);
  });

  test(`the funnel page fits a phone in ${locale}`, async ({ browser, baseURL }, testInfo) => {
    const context = await browser.newContext({ viewport: { width: 390, height: 844 } });
    const page = await context.newPage();
    await signIn(page, baseURL!, 'admin', locale);
    await page.goto('/admin/tutorials');
    await expect(page.locator('[data-section="steps"]')).toBeVisible();

    const [scrollWidth, viewport] = await page.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);

    expect(scrollWidth).toBeLessThanOrEqual(viewport);
    await proof(page, testInfo, `funnel-${locale}-390`, true);
    await context.close();
  });
}

test('the older version of the tutorial is one click away', async ({ page, baseURL }) => {
  await signIn(page, baseURL!, 'admin', 'en');
  await page.goto('/admin/tutorials');

  await page.locator('.tf-picker a[data-version="1"]').click();

  await expect(page.locator('[data-stat="started"]')).toHaveText('3');
  await expect(page.locator('.tf-picker a[aria-current="page"]')).toHaveAttribute('data-version', '1');
});

test('a player who is not an admin gets 403 and sees no funnel', async ({ page, baseURL }, testInfo) => {
  await signIn(page, baseURL!, 'user', 'en');

  const response = await page.goto('/admin/tutorials');

  expect(response?.status()).toBe(403);
  await expect(page.locator('[data-section="steps"]')).toHaveCount(0);
  await proof(page, testInfo, 'funnel-403-non-admin');
});

test('an anonymous visitor is sent to sign in', async ({ page }) => {
  const response = await page.request.get('/admin/tutorials', { maxRedirects: 0 });

  expect([302, 401]).toContain(response.status());
});
