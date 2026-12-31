import { defineConfig, devices } from "@playwright/test"

import { CONSENT_COOKIE, CONSENT_VERSION } from "./lib/consent"

/**
 * End-to-end and accessibility tests for the public site.
 *
 * These expect the Laravel API at API_INTERNAL_URL (default http://127.0.0.1:8000), seeded with
 * `php artisan db:seed --class=DevelopmentSeeder`, so that dev navigation exists. Locally,
 * Playwright reuses a running `pnpm dev`. In CI it builds and starts the production server
 * (SITE_ENV=development, so the showcase stays available).
 */
const PORT = Number(process.env.E2E_PORT ?? 3000)

/**
 * Sprint 6: tests start with optional cookies already refused, so the consent banner doesn't cover
 * the page. tests/e2e/marketing.spec.ts clears this to test the banner itself.
 */
const consentRefused = {
  cookies: [{
    name: CONSENT_COOKIE, value: encodeURIComponent(JSON.stringify({ v: CONSENT_VERSION, analytics: false, marketing: false, at: "2026-12-31T00:00:00.000Z" })),
    domain: "localhost", path: "/", expires: -1, httpOnly: false, secure: false, sameSite: "Lax" as const,
  }],
  origins: [],
}

export default defineConfig({
  testDir: "./tests/e2e",
  fullyParallel: true,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  // Locally the dev server compiles routes on first visit, so navigations can take several seconds
  // under parallel load. CI runs the production build, where this headroom is unused.
  expect: { timeout: process.env.CI ? 5_000 : 15_000 },
  reporter: process.env.CI ? [["list"], ["html", { open: "never" }]] : "list",
  use: {
    baseURL: `http://localhost:${PORT}`,
    trace: "retain-on-failure",
    storageState: consentRefused,
  },
  projects: [
    { name: "desktop-chromium", testIgnore: /publication-consistency/, use: { ...devices["Desktop Chrome"], viewport: { width: 1440, height: 900 } } },
    { name: "mobile-chromium", testIgnore: /publication-consistency/, use: { ...devices["Pixel 7"] } },
    // Unpublishes a shared fixture, so it runs alone after the other projects (Sprint 5 §3.2).
    {
      name: "publication-consistency",
      testMatch: /publication-consistency/,
      dependencies: ["desktop-chromium", "mobile-chromium"],
      use: { ...devices["Desktop Chrome"] },
    },
  ],
  webServer: {
    command: process.env.CI ? `pnpm build && pnpm start --port ${PORT}` : `pnpm dev --port ${PORT}`,
    url: `http://localhost:${PORT}`,
    reuseExistingServer: !process.env.CI,
    timeout: 180_000,
  },
})
