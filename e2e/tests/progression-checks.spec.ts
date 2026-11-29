import { expect, test } from '@playwright/test';
import { proof, signIn } from './proof';

// Staging, 29 Nov 2026: "Review and publish" listed hundreds of findings flat, notes mixed with errors, and
// in English whatever the site language. They are now grouped by kind with counts; notes start folded.
// Read only: the editor spec that runs after this one builds its tree on the same draft.

for (const locale of ['fr', 'en'] as const) {
  test(`checks are grouped, counted and translated (${locale})`, async ({ page, baseURL }, testInfo) => {
    await page.setViewportSize({ width: 1600, height: 1000 });
    await signIn(page, baseURL!, 'admin', locale);
    await page.goto('/admin/progression');
    await expect(page.locator('#progression-editor')).toHaveAttribute('data-ready', 'true');

    await page.locator('[data-action="review"]').click();
    const checks = page.locator('[data-section="checks"]');
    await expect(checks.locator('[data-summary]')).toBeVisible();

    const groups = checks.locator('details.pe-findings__group');
    await expect(groups.first()).toBeVisible();
    for (const group of await groups.all()) {
      const count = Number(await group.locator('[data-count]').getAttribute('data-count'));
      await expect(group.locator('li')).toHaveCount(count);
    }
    const english = /no milestone on this stage|nothing to deliver|requires .* from stage/;
    if (locale === 'fr') await expect(checks).not.toContainText(english);
    await proof(page, testInfo, `05-checks-after-e2e-seed-${locale}-1600`);
  });
}
