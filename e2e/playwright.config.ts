import { defineConfig, devices } from '@playwright/test';

// The Laravel app is started by `webServer` below with a fresh SQLite database seeded by
// Database\Seeders\E2ESeeder (deterministic data). Frontend assets must be built first (`npm run build`).
const PORT = Number(process.env.E2E_PORT ?? 8001);
const baseURL = process.env.E2E_BASE_URL ?? `http://127.0.0.1:${PORT}`;

// Slow screenshot-proof specs: CI skips them on pull requests (E2E_SKIP_PROOF=1) and runs them on main and nightly.
const slowProofSpecs = ['**/redesign2-proof.spec.ts', '**/polish-proof.spec.ts', '**/admin-proof.spec.ts'];

export default defineConfig({
  testDir: './tests',
  testIgnore: process.env.E2E_SKIP_PROOF ? slowProofSpecs : undefined,
  fullyParallel: false,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  workers: 1,
  reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
  use: {
    baseURL,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  // CHROME_PATH: a system Chrome where the bundled one cannot run (NixOS).
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'], launchOptions: process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH } : {} } }],
  webServer: process.env.E2E_BASE_URL
    ? undefined
    : {
        command: `sh ./serve.sh ${PORT}`,
        url: `${baseURL}/up`,
        reuseExistingServer: !process.env.CI,
        timeout: 120_000,
      },
});
