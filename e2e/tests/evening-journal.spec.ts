import { expect, test } from '@playwright/test';
import { proof, signIn } from './proof';

for (const [locale, copied] of [['en', 'Copied'], ['fr', 'Copié']] as const) {
  test(`an admin copies the journal of an evening (${locale})`, async ({ page, baseURL, context }, testInfo) => {
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await signIn(page, baseURL!, 'admin', locale);
    await page.goto('/admin/journal');
    const journal = await page.locator(`[data-journal="${locale}"]`).textContent();

    await page.locator(`[data-journal-copy="${locale}"]`).click();
    await expect(page.locator(`[data-journal-copy="${locale}"]`)).toHaveText(copied);
    expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(journal);
    await page.evaluate(() => scrollTo(0, 0));
    await proof(page, testInfo, `evening-journal-${locale}-desktop`, true);

    await page.setViewportSize({ width: 390, height: 844 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
    await page.evaluate(() => scrollTo(0, 0));
    await proof(page, testInfo, `evening-journal-${locale}-phone`, true);
  });
}
