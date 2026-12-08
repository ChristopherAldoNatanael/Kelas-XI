// @ts-check
const { defineConfig, devices } = require("@playwright/test");

/**
 * Konfigurasi test end-to-end PetHeal.
 *
 * Prasyarat (lihat e2e/README.md):
 *   1. Server web hidup:  php artisan serve --host=127.0.0.1 --port=8000
 *   2. Data uji tersedia: APP_ENV=local php artisan petheal:e2e-provision
 *
 * Base URL dapat diganti tanpa mengubah kode:
 *   E2E_BASE_URL=https://xxx.ngrok-free.app npm test
 */
const BASE_URL = process.env.E2E_BASE_URL || "http://127.0.0.1:8000";

module.exports = defineConfig({
  testDir: "./tests",
  timeout: 60_000,
  expect: { timeout: 10_000 },
  fullyParallel: false,
  workers: 1,
  retries: process.env.CI ? 2 : 0,
  reporter: [["list"], ["html", { open: "never", outputFolder: "playwright-report" }]],
  use: {
    baseURL: BASE_URL,
    trace: "on-first-retry",
    screenshot: "only-on-failure",
    video: process.env.CI ? "retain-on-failure" : "off",
    locale: "id-ID",
    timezoneId: "Asia/Jakarta",
    ignoreHTTPSErrors: true,
  },
  projects: [
    {
      name: "chromium",
      use: { ...devices["Desktop Chrome"], viewport: { width: 1366, height: 900 } },
    },
  ],
});
