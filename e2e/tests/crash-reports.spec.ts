import { expect, test } from '@playwright/test';
import { proof, signIn } from './proof';

// The crash page (Arffornia/docs#65) opens both texts on their last lines: the crash is at the end of the log.

for (const theme of ['dark', 'light'] as const) {
  test(`crash report page opens the crash file and the log at the bottom (${theme})`, async ({ page, baseURL }, testInfo) => {
    await signIn(page, baseURL!, 'admin', 'en');
    await page.goto('/admin/crash-reports/1');
    await page.evaluate((t) => { document.documentElement.dataset.theme = t; }, theme);

    for (const field of ['crash_report', 'latest_log']) {
      const box = page.locator(`[data-crash-text="${field}"]`);
      // Where the last line of the text sits relative to the scroll box: inside it means the box opened at the bottom.
      const layout = await box.evaluate((el) => {
        const text = el.querySelector('pre')!.firstChild!;
        const range = document.createRange();
        range.setStart(text, text.textContent!.length - 1);
        range.setEnd(text, text.textContent!.length);
        const line = range.getBoundingClientRect();
        const rect = el.getBoundingClientRect();
        return { overflows: el.scrollHeight > el.clientHeight, lineTop: line.top, lineBottom: line.bottom, boxTop: rect.top, boxBottom: rect.bottom };
      });
      expect(layout.overflows, `${field} overflows its box`).toBe(true);
      expect(layout.lineBottom, `${field} shows its last line`).toBeLessThanOrEqual(layout.boxBottom + 1);
      expect(layout.lineTop, `${field} shows its last line`).toBeGreaterThanOrEqual(layout.boxTop);
    }
    await proof(page, testInfo, `crash-report-${theme}`, true);
  });
}
