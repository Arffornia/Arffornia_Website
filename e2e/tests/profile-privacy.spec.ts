import { expect, test } from '@playwright/test';
import { markOnline, proof, signIn } from './proof';

const progressSwitch = '.profile-privacy .privacy-switch:not([data-rankings-switch]):not([data-online-switch]):not([data-badges-switch]) [data-privacy-switch]';

// Staging, 29 Nov 2026: /profile/<name> had the streak calendar but no way to make the progress private;
// the switch only existed on /progression/<name>.

for (const locale of ['fr', 'en'] as const) {
  for (const width of [1366, 390]) {
    test(`the owner switches their progress private from the profile (${locale}, ${width}px)`, async ({ page, baseURL }, testInfo) => {
      await page.setViewportSize({ width, height: width < 600 ? 844 : 900 });
      await signIn(page, baseURL!, 'user', locale);
      await page.goto('/profile/E2E_Gold');

      const privacy = page.locator(progressSwitch);
      await expect(privacy).toBeVisible();
      await expect(privacy).toBeChecked();
      await proof(page, testInfo, `01-profile-after-user-${locale}-${width}`, true);

      const saved = page.waitForResponse((r) => r.url().includes('/visibility') && r.request().method() === 'PUT');
      await privacy.uncheck();
      expect((await saved).status()).toBe(200);
      await page.reload();
      await expect(page.locator(progressSwitch)).not.toBeChecked();

      const restored = page.waitForResponse((r) => r.url().includes('/visibility'));
      await page.locator(progressSwitch).check();
      expect((await restored).status()).toBe(200);
    });
  }
}

test('an admin sees the switch on any profile', async ({ page, baseURL }, testInfo) => {
  await signIn(page, baseURL!, 'admin', 'en');
  await page.goto('/profile/E2E_Silver');

  await expect(page.locator(progressSwitch)).toBeVisible();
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

test('the owner leaves the home rankings from the profile', async ({ page, baseURL }, testInfo) => {
  await signIn(page, baseURL!, 'user', 'en');
  await page.goto('/');
  await expect(page.locator('[data-podium-name]', { hasText: 'E2E_Gold' }).first()).toBeAttached();

  await page.goto('/profile/E2E_Gold');
  const rankings = page.locator('[data-rankings-switch] [data-privacy-switch]');
  await expect(rankings).toBeChecked();
  const saved = page.waitForResponse((r) => r.url().endsWith('/profile/rankings') && r.request().method() === 'PUT');
  await rankings.uncheck();
  expect((await saved).status()).toBe(200);

  await page.goto('/');
  await expect(page.locator('[data-podium-name]', { hasText: 'E2E_Gold' })).toHaveCount(0);
  await proof(page.locator('.home-halls'), testInfo, 'rankings-without-gold');

  await page.goto('/profile/E2E_Gold');
  const restored = page.waitForResponse((r) => r.url().endsWith('/profile/rankings'));
  await page.locator('[data-rankings-switch] [data-privacy-switch]').check();
  expect((await restored).status()).toBe(200);
});

test('the owner hides when they are online, and visitors stop seeing it', async ({ page, baseURL }, testInfo) => {
  await markOnline(page, 'E2E_Gold');
  await signIn(page, baseURL!, 'user', 'en');
  await page.goto('/profile/E2E_Gold');
  const online = page.locator('[data-online-switch] [data-privacy-switch]');
  await expect(online).toBeChecked();
  await expect(page.locator('[data-profile-online]')).toHaveAttribute('data-profile-online', 'true');

  const saved = page.waitForResponse((r) => r.url().endsWith('/profile/online') && r.request().method() === 'PUT');
  await online.uncheck();
  expect((await saved).status()).toBe(200);
  await proof(page.locator('.profile-privacy'), testInfo, 'profile-online-switch-off');

  // The owner still sees their own presence; a guest no longer does.
  await page.reload();
  await expect(page.locator('[data-profile-online]')).toHaveCount(1);
  await page.context().clearCookies();
  await signIn(page, baseURL!, 'guest', 'en');
  await page.goto('/profile/E2E_Gold');
  await expect(page.locator('[data-profile-online]')).toHaveCount(0);
  await expect(page.locator('[data-profile-facts]')).not.toContainText('Last seen');

  await signIn(page, baseURL!, 'user', 'en');
  await page.goto('/profile/E2E_Gold');
  const restored = page.waitForResponse((r) => r.url().endsWith('/profile/online'));
  await page.locator('[data-online-switch] [data-privacy-switch]').check();
  expect((await restored).status()).toBe(200);
});

test('a player who hides when online shows no presence to others, but to an admin', async ({ page, baseURL }) => {
  await markOnline(page, 'E2E_Silver');
  await signIn(page, baseURL!, 'user', 'en');
  await page.goto('/profile/E2E_Silver');
  await expect(page.locator('[data-profile-online]')).toHaveCount(0);

  await page.context().clearCookies();
  await signIn(page, baseURL!, 'admin', 'en');
  await page.goto('/profile/E2E_Silver');
  await expect(page.locator('[data-profile-online]')).toHaveAttribute('data-profile-online', 'true');
});
