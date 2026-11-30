import { expect, test } from '@playwright/test';
import { proof, signIn } from './proof';

// Achievements and badges (spec 024). Data: Database\Seeders\DemoAchievements, through the E2E seed.

for (const width of [1440, 390]) {
  test(`the catalogue lists visible and hidden badges but no secret at ${width}px`, async ({ page, baseURL }, testInfo) => {
    await page.setViewportSize({ width, height: width < 600 ? 844 : 900 });
    await signIn(page, baseURL!, 'guest', 'fr');
    await page.goto('/badges');

    await expect(page.locator('[data-badge="arffornia:goal_getter"]')).toContainText('Chasseur d\'objectifs');
    await expect(page.locator('[data-badge="arffornia:night_shift"]')).toContainText('Badge caché');
    await expect(page.locator('[data-badge="arffornia:eat_cake"]')).toHaveCount(0);
    await expect(page.locator('body')).not.toHaveCSS('overflow-x', 'scroll');
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);

    await page.locator('[data-badge-filter="fun"]').click();
    await expect(page.locator('[data-badge="arffornia:goal_getter"]')).toBeHidden();
    await expect(page.locator('[data-badge="arffornia:unboxing"]')).toBeVisible();
    await proof(page, testInfo, `badges-catalogue-${width}`, true);
  });
}

test('a profile shows the showcase, the score and the wall with progress', async ({ page, baseURL }, testInfo) => {
  await signIn(page, baseURL!, 'guest', 'en');
  await page.goto('/profile/E2E_Silver');

  await expect(page.locator('[data-profile-showcase] .badge')).toHaveCount(3);
  await expect(page.locator('[data-badge-score]')).toHaveText('23');
  const factory = page.locator('[data-badge="arffornia:never_sleeps"]');
  await expect(factory).toContainText('The Factory Never Sleeps II');
  await expect(factory.getByRole('progressbar')).toHaveAttribute('aria-valuenow', '23480');
  await expect(page.locator('[data-badge-pin]')).toHaveCount(0);
  await proof(page.locator('#badges'), testInfo, 'badges-wall');
});

test('the owner pins badges to the showcase', async ({ page, baseURL }) => {
  await signIn(page, baseURL!, 'guest', 'en');
  await page.goto('/_e2e/login/E2E_Silver');
  await page.goto('/profile/E2E_Silver');
  const pins = page.locator('[data-badge-pin][aria-pressed="true"]');
  const toggle = async (id: string): Promise<void> => {
    const saved = page.waitForResponse((r) => r.url().endsWith('/profile/badges/showcase') && r.request().method() === 'PUT');
    await page.locator(`[data-badge-pin="arffornia:${id}"]`).click();
    expect((await saved).status()).toBe(200);
  };
  await expect(pins).toHaveCount(3);

  await toggle('eat_cake');
  await expect(pins).toHaveCount(2);
  await toggle('liftoff');
  await expect(pins).toHaveCount(3);

  await page.reload();
  await expect(page.locator('[data-profile-showcase] a').first()).toHaveAttribute('href', /core_business/);
  await expect(page.locator('[data-badge-pin="arffornia:liftoff"]')).toHaveAttribute('aria-pressed', 'true');

  // back to the seeded picks for the other tests
  await toggle('liftoff');
  await toggle('eat_cake');
  await expect(pins).toHaveCount(3);
});

test('the badge page names the first earner and the scoreboard ranks public walls', async ({ page, baseURL }) => {
  await signIn(page, baseURL!, 'guest', 'en');
  await page.goto('/badges/arffornia:goal_getter');
  await expect(page.locator('.badge-page__first')).toContainText('E2E_Gold');

  await page.goto('/badges/scoreboard');
  const rows = page.locator('[data-scoreboard] .badges-board__who b');
  await expect(rows).toHaveText(['E2E_Silver', 'E2E_Gold', 'E2E_Bronze']);
});

test('an admin edits an achievement with a live lint', async ({ page, baseURL }, testInfo) => {
  await signIn(page, baseURL!, 'admin', 'en');
  await page.goto('/admin/achievements/arffornia:goal_getter/edit');
  await expect(page.locator('[data-ach-preview] .ach-admin__card')).toHaveCount(6);

  const json = page.locator('[data-ach-json]');
  await json.fill((await json.inputValue()).replace('"visibility": "visible"', '"visibility": "hidden"'));
  await expect(page.locator('[data-ach-findings] .is-error').first()).toContainText('hint');
  await proof(page, testInfo, 'badges-admin-edit', true);
});
