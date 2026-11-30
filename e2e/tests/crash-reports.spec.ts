import { expect, test } from '@playwright/test';
import { proof, signIn } from './proof';

// The crash page (Arffornia/docs#65): the crash file opens on its first lines (the exception) and the log on its
// last lines (where the game crashed).

for (const theme of ['dark', 'light'] as const) {
  test(`crash report page opens the crash file at the top and the log at the bottom (${theme})`, async ({ page, baseURL }, testInfo) => {
    await signIn(page, baseURL!, 'admin', 'en');
    await page.goto('/admin/crash-reports/1');
    await page.evaluate((t) => { document.documentElement.dataset.theme = t; }, theme);

    for (const [field, end] of [['crash_report', 'first'], ['latest_log', 'last']] as const) {
      const box = page.locator(`[data-crash-text="${field}"]`);
      // Where the first or last character of the text sits relative to the scroll box: inside it means the box opened there.
      const layout = await box.evaluate((el, end) => {
        const text = el.querySelector('pre')!.firstChild!;
        const at = end === 'first' ? 0 : text.textContent!.length - 1;
        const range = document.createRange();
        range.setStart(text, at);
        range.setEnd(text, at + 1);
        const line = range.getBoundingClientRect();
        const rect = el.getBoundingClientRect();
        return { overflows: el.scrollHeight > el.clientHeight, lineTop: line.top, lineBottom: line.bottom, boxTop: rect.top, boxBottom: rect.bottom };
      }, end);
      expect(layout.overflows, `${field} overflows its box`).toBe(true);
      expect(layout.lineBottom, `${field} shows its ${end} line`).toBeLessThanOrEqual(layout.boxBottom + 1);
      expect(layout.lineTop, `${field} shows its ${end} line`).toBeGreaterThanOrEqual(layout.boxTop);
    }
    await proof(page, testInfo, `crash-report-${theme}`, true);
  });
}
