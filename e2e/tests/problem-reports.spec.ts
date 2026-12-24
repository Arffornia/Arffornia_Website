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

test('a player reads the status and the answer an admin gave', async ({ page, baseURL }) => {
  await signIn(page, baseURL!, 'user', 'en');
  await page.goto('/profile');
  await page.getByRole('link', { name: 'My reports' }).click();

  await expect(page.locator('[data-report="problem-2"]')).toContainText('Fixed in today’s update');
  await expect(page.locator('[data-report^="crash-"]')).toContainText('Being looked at');
  await expect(page.locator('[data-report="problem-1"]')).toHaveCount(0);
});

test('an admin settles a report, then opens it again', async ({ page, baseURL }) => {
  await signIn(page, baseURL!, 'admin', 'en');
  await page.goto('/admin/problem-reports/1');
  await page.getByLabel('Status').selectOption('fixed');
  await page.getByRole('button', { name: 'Save the answer' }).click();
  await expect(page.locator('.ui-problem-table')).toHaveCount(0);

  await page.getByRole('link', { name: 'Fixed', exact: true }).click();
  await page.locator('.ui-problem-table tbody tr', { hasText: 'My Smelter' }).getByRole('link', { name: 'Open', exact: true }).click();
  await page.getByLabel('Status').selectOption('received');
  await page.getByRole('button', { name: 'Save the answer' }).click();

  await expect(page.locator('.ui-problem-table tbody tr')).toHaveCount(1);
});
