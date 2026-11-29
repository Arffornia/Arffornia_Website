import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import type { Locator, Page, TestInfo } from '@playwright/test';

/** Attaches a screenshot to the report and, with E2E_PROOF_DIR set, keeps a copy there for a human review. */
export async function proof(target: Page | Locator, testInfo: TestInfo, name: string, fullPage = false): Promise<void> {
  const body = 'goto' in target ? await target.screenshot({ fullPage }) : await target.screenshot();
  await testInfo.attach(name, { body, contentType: 'image/png' });
  const dir = process.env.E2E_PROOF_DIR;
  if (dir) {
    mkdirSync(dir, { recursive: true });
    writeFileSync(join(dir, `${name}.png`), body);
  }
}

export const accounts = { guest: null, user: 'E2E_Gold', team: 'E2E_Teammate', admin: 'E2E_Admin' } as const;
export type Role = keyof typeof accounts;

/** Marks seeded players as just seen by the game server, so they show as online whenever the test runs. */
export async function markOnline(page: Page, ...names: string[]): Promise<void> {
  for (const name of names) await page.request.get(`/_e2e/seen/${name}`);
}

/** Picks the site language through its cookie, then logs in through the testing-only route. */
export async function signIn(page: Page, baseURL: string, role: Role, locale: 'en' | 'fr'): Promise<void> {
  await page.context().addCookies([{ name: 'locale', value: locale, url: baseURL }]);
  const name = accounts[role];
  if (name) await page.goto(`/_e2e/login/${name}`);
}
