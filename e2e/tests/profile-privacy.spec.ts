import { expect, test } from '@playwright/test';
import { proof, signIn } from './proof';

// Staging, 29 Nov 2026: /profile/<name> had the streak calendar but no way to make the progress private;
// the switch only existed on /progression/<name>.

for (const locale of ['fr', 'en'] as const) {
  for (const width of [1366, 390]) {
    test(`the owner switches their progress private from the profile (${locale}, ${width}px)`, async ({ page, baseURL }, testInfo) => {
      await page.setViewportSize({ width, height: width < 600 ? 844 : 900 });
      await signIn(page, baseURL!, 'user', locale);
      await page.goto('/profile/E2E_Gold');

      const privacy = page.locator('.profile-privacy [data-privacy-switch]');
      await expect(privacy).toBeVisible();
      await expect(privacy).toBeChecked();
      await proof(page, testInfo, `01-profile-after-user-${locale}-${width}`, true);

      const saved = page.waitForResponse((r) => r.url().includes('/visibility') && r.request().method() === 'PUT');
      await privacy.uncheck();
      expect((await saved).status()).toBe(200);
      await page.reload();
      await expect(page.locator('.profile-privacy [data-privacy-switch]')).not.toBeChecked();

      const restored = page.waitForResponse((r) => r.url().includes('/visibility'));
      await page.locator('.profile-privacy [data-privacy-switch]').check();
      expect((await restored).status()).toBe(200);
    });
  }
}

test('an admin sees the switch on any profile', async ({ page, baseURL }, testInfo) => {
  await signIn(page, baseURL!, 'admin', 'en');
  await page.goto('/profile/E2E_Silver');

  await expect(page.locator('.profile-privacy [data-privacy-switch]')).toBeVisible();
  await proof(page, testInfo, '01-profile-after-admin-en-1280', true);
});

test('a guest and another player see no switch', async ({ page, baseURL }, testInfo) => {
  await signIn(page, baseURL!, 'guest', 'fr');
  await page.goto('/profile/E2E_Gold');
  await expect(page.locator('[data-privacy-switch]')).toHaveCount(0);
  await proof(page, testInfo, '01-profile-after-guest-fr-1280', true);

  await signIn(page, baseURL!, 'user', 'fr');
  await page.goto('/profile/E2E_Silver');
  await expect(page.locator('[data-privacy-switch]')).toHaveCount(0);
});
