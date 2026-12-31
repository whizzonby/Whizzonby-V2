/**
 * Admin performance measurement (Sprint 5 §41). Development only.
 *
 *   DEV_ADMIN_PASSWORD=... node scripts/measure-admin.mjs [runs]
 *
 * Load volume first: php artisan crm:fixtures --volume=500. Signs in as the [DEV] Super
 * Administrator and loads each admin screen `runs` times (default 5) in a warm browser, recording
 * the median time to the "load" event and to network idle (Livewire lazy parts included), plus
 * the server response time for the document. Results are local-machine figures on
 * `php artisan serve` (single-threaded), not production numbers.
 */
import { chromium } from "@playwright/test"

const ADMIN = process.env.ADMIN_URL ?? "http://127.0.0.1:8000/admin"
const PASSWORD = process.env.DEV_ADMIN_PASSWORD
if (!PASSWORD) throw new Error("Set DEV_ADMIN_PASSWORD")
const runs = Number(process.argv[2] ?? 5)
const pages = ["", "business-development", "business-development/organisations", "business-development/opportunities",
  "business-development/pipeline-board", "business-development/tasks", "business-development/calendar", "business-development/activities",
  "commercial/proposals", "reports/pipeline", "reports/forecast"]

const median = (xs) => [...xs].sort((a, b) => a - b)[Math.floor(xs.length / 2)]
const browser = await chromium.launch()
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } })
await page.goto(`${ADMIN}/login`)
await page.getByLabel("Email address").fill("super-administrator@example.test")
await page.getByRole("textbox", { name: "Password" }).fill(PASSWORD)
await page.getByRole("button", { name: /sign in/i }).click()
await page.waitForURL((u) => !u.pathname.endsWith("/login"))

const rows = []
for (const p of pages) {
  const load = [], idle = [], ttfb = []
  for (let i = 0; i < runs + 1; i++) {
    const t0 = Date.now()
    await page.goto(`${ADMIN}/${p}`, { waitUntil: "load" })
    const t1 = Date.now()
    await page.waitForLoadState("networkidle")
    const t2 = Date.now()
    const nav = await page.evaluate(() => performance.getEntriesByType("navigation")[0]?.responseStart ?? 0)
    if (i === 0) continue // first visit warms OPcache and route caches
    load.push(t1 - t0); idle.push(t2 - t0); ttfb.push(Math.round(nav))
  }
  rows.push({ page: `/admin/${p}`, ttfb_ms: median(ttfb), load_ms: median(load), idle_ms: median(idle) })
}
await browser.close()
console.table(rows)
console.log(JSON.stringify(rows))
