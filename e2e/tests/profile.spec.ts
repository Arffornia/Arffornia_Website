import { expect, test, type Page } from '@playwright/test';
import { markOnline, proof, signIn } from './proof';

// The profile banner (direction 6): the skin on the left, the name, roles, stage, team, presence and facts drawn
// over the banner image, at desktop and phone widths.

async function expectInside(page: Page, inner: string, outer: string): Promise<void> {
  const [a, b] = await Promise.all([page.locator(inner).boundingBox(), page.locator(outer).boundingBox()]);
  expect(a && b, `${inner} and ${outer} are on the page`).toBeTruthy();
  expect(a!.x).toBeGreaterThanOrEqual(b!.x);
  expect(a!.y).toBeGreaterThanOrEqual(b!.y);
  expect(a!.x + a!.width).toBeLessThanOrEqual(b!.x + b!.width + 0.5);
  expect(a!.y + a!.height).toBeLessThanOrEqual(b!.y + b!.height + 0.5);
}

for (const width of [1440, 390]) {
  test(`the name, tags and facts are overlaid on the banner at ${width}px`, async ({ page, baseURL }, testInfo) => {
    await page.setViewportSize({ width, height: width < 600 ? 844 : 900 });
    await markOnline(page, 'E2E_Gold');
    await signIn(page, baseURL!, 'guest', 'en');
    await page.goto('/profile/E2E_Gold');

    for (const part of ['[data-profile-name]', '[data-profile-tags]', '[data-profile-facts]', '.profile-banner__skin']) {
      await expectInside(page, part, '.profile-banner');
    }
    await expect(page.locator('[data-profile-name]')).toHaveText('E2E_Gold');
    await expect(page.locator('[data-profile-tags]')).toContainText('Stage 1');
    await expect(page.locator('[data-profile-tags]')).toContainText('Team');
    await expect(page.locator('[data-profile-online]')).toHaveText('Online');
    await expect(page.locator('[data-profile-facts]')).toContainText('Brass Works');
    await expect(page.locator('[data-profile-facts]')).toContainText('No milestone picked');

    const [scrollWidth, viewport] = await page.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
    expect(scrollWidth).toBeLessThanOrEqual(viewport);
    await proof(page.locator('.profile-banner'), testInfo, `profile-banner-${width}`);
  });
}

test('the profile shows the week, the heatmap, the next milestones and recent events', async ({ page, baseURL }) => {
  await signIn(page, baseURL!, 'guest', 'en');
  await page.goto('/profile/E2E_Gold');

  await expect(page.locator('[data-streak-week] > li')).toHaveCount(7);
  await expect(page.locator('.profile-day--today')).toHaveCount(1);
  await expect(page.locator('.profile-heat__week')).toHaveCount(26);
  await expect(page.locator('[data-profile-next] > *').first(), 'milestones come before the delivery they lead to').toHaveAttribute('data-milestone', /.+/);
  await expect(page.locator('[data-profile-next] [data-milestone]').first()).toContainText('Hot Metal');
  const bar = page.locator('[data-profile-next] [role="progressbar"]');
  await expect(bar).toHaveAttribute('aria-valuenow', '40');
  await expect(bar).toHaveAttribute('aria-valuemax', '64');
  await expect(page.locator('[data-profile-next] .ui-meter__cap')).toHaveText(/Machine Casing\s*40 \/ 64 delivered/);
  await expect(page.locator('[data-profile-recent]')).toContainText('Delivered 40 Machine Casing');
});

test('a team member sees the shared progression switch; a guest sees no privacy panel', async ({ page, baseURL }) => {
  await page.context().addCookies([{ name: 'locale', value: 'en', url: baseURL! }]);
  await page.goto('/_e2e/login/E2E_Teammate');
  await page.goto('/profile/E2E_Gold');
  await expect(page.locator('.profile-privacy [data-privacy-switch]')).toHaveCount(1);
  await expect(page.locator('[data-online-switch]')).toHaveCount(0);

  await page.context().clearCookies();
  await page.goto('/profile/E2E_Gold');
  await expect(page.locator('.profile-privacy')).toHaveCount(0);
});
