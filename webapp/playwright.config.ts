import { defineConfig } from '@playwright/test';

/**
 * Browser journey for the marketplace checkout and contact reveal. It runs against a built webapp (preview) and a
 * disposable sandbox API seeded with fictional data (e2e/start-api.sh). Run with `npm run e2e`.
 */
export default defineConfig({
  testDir: './e2e',
  testMatch: '**/*.spec.ts',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  timeout: 60_000,
  reporter: [['list']],
  use: {
    baseURL: 'http://127.0.0.1:4173',
    // CI installs Playwright's Chromium; locally the system Chrome is used.
    channel: process.env.CI ? undefined : 'chrome',
    trace: 'retain-on-failure',
    // The OTP provider's script is not needed by any test; blocking it keeps an outage there from failing the run.
    launchOptions: { args: ['--host-resolver-rules=MAP verify.msg91.com 127.0.0.1:9'] },
  },
  webServer: [
    { command: 'bash e2e/start-api.sh', url: 'http://127.0.0.1:8000/api/v1/marketplace/billing/plans', reuseExistingServer: false, timeout: 120_000, stdout: 'ignore', stderr: 'ignore' },
    { command: 'npx vite preview --host 127.0.0.1 --port 4173 --strictPort', url: 'http://127.0.0.1:4173', reuseExistingServer: false, timeout: 60_000 },
  ],
});
