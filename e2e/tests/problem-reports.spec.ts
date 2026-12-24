import { expect, test } from '@playwright/test';
import { proof, signIn } from './proof';

for (const [locale, theme] of [['en', 'dark'], ['fr', 'light']] as const) {
  test(`problem report pages show the report and its screenshot (${locale}, ${theme})`, async ({ page, baseURL }, testInfo) => {
    await signIn(page, baseURL!, 'admin', locale);
    await page.goto('/admin/problem-reports');
    await page.evaluate((t) => { document.documentElement.dataset.theme = t; }, theme);
    await expect(page.locator('.ui-problem-table tbody tr')).toHaveCount(1);
    await proof(page, testInfo, `problem-reports-${locale}-${theme}`, true);

    await page.goto('/admin/problem-reports/1');
    await page.evaluate((t) => { document.documentElement.dataset.theme = t; }, theme);
    await expect.poll(() => page.locator('.ui-problem-shot').evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(1920);
    await proof(page, testInfo, `problem-report-${locale}-${theme}`, true);
  });
}

test('an admin handles a report, then reopens it', async ({ page, baseURL }) => {
  await signIn(page, baseURL!, 'admin', 'en');
  await page.goto('/admin/problem-reports/1');
  await page.getByRole('button', { name: 'Mark as handled' }).click();
  await expect(page.locator('.ui-problem-table')).toHaveCount(0);

  await page.getByRole('link', { name: 'Handled', exact: true }).click();
  await page.getByRole('link', { name: 'Open', exact: true }).click();
  await page.getByRole('button', { name: 'Reopen' }).click();

  await expect(page.locator('.ui-problem-table tbody tr')).toHaveCount(1);
});
