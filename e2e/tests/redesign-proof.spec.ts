import { expect, test } from '@playwright/test';
import { proof, signIn, type Role } from './proof';

// Proof screenshots of the redesign (home, /mods, navbar) for every role, language and width, and no
// horizontal scroll anywhere. With E2E_PROOF_DIR set the shots are kept for a human review. Dark, as the mockups.

test.use({ colorScheme: 'dark' });

for (const width of [1920, 1440, 390]) {
  for (const role of ['guest', 'user', 'admin'] as Role[]) {
    for (const locale of ['en', 'fr'] as const) {
      test(`home, mods and navbar fit at ${width}px for ${role} in ${locale}`, async ({ page, baseURL }, testInfo) => {
        await page.setViewportSize({ width, height: width < 600 ? 844 : 900 });
        await signIn(page, baseURL!, role, locale);

        for (const [name, path] of [['home', '/'], ['mods', '/mods']] as const) {
          await page.goto(path);
          await page.evaluate(async () => {
            for (let y = 0; y < document.body.scrollHeight; y += 500) {
              window.scrollTo(0, y);
              await new Promise((resolve) => setTimeout(resolve, 30));
            }
            window.scrollTo(0, 0);
          });
          await page.waitForLoadState('networkidle');

          const [scrollWidth, viewport] = await page.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
          expect(scrollWidth, `${path} has no horizontal scroll`).toBeLessThanOrEqual(viewport);
          await proof(page, testInfo, `${name}-${role}-${locale}-${width}`, true);
        }
        await proof(page.locator('body > header'), testInfo, `navbar-${role}-${locale}-${width}`);
      });
    }
  }
}
