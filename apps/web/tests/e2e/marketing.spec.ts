import AxeBuilder from "@axe-core/playwright"
import { expect, test } from "@playwright/test"

/*
 * Sprint 6: consent, consent-gated analytics, empty Insights, newsletter token pages and the
 * analytics relay. Runs with no live articles (the editorial drafts are unpublished).
 */

test.describe("Insights before any article is live", () => {
  test("listing, newsletter, articles, topics and campaigns are real 404s", async ({ request }) => {
    for (const url of ["/insights", "/newsletter", "/insights/modernising-legacy-software-without-disrupting-business-operations", "/insights/topics/cloud-and-devops", "/insights/authors/whizzonby-engineering", "/campaigns/dev-fixture-cloud-cost-review"]) {
      expect((await request.get(url)).status(), url).toBe(404)
    }
  })

  test("drafts never reach the sitemap or the home page", async ({ request }) => {
    expect(await (await request.get("/")).text()).not.toContain("Modernising Legacy Software")
    expect(await (await request.get("/sitemap.xml")).text()).not.toContain("/insights/")
  })
})

test.describe("cookie consent", () => {
  // No stored choice: the banner must appear.
  test.use({ storageState: { cookies: [], origins: [] } })

  test("nothing optional is sent before a choice, and rejecting sends nothing", async ({ page }) => {
    const beacons: string[] = []
    page.on("request", (r) => { if (r.url().includes("/api/analytics")) beacons.push(r.url()) })
    await page.goto("/about")
    const banner = page.getByRole("region", { name: "Cookies on this website" })
    await expect(banner).toBeVisible()
    await page.waitForTimeout(500)
    expect(beacons).toHaveLength(0)

    await page.getByRole("button", { name: "Reject optional cookies" }).click()
    await expect(banner).toBeHidden()
    await page.goto("/services")
    await page.waitForTimeout(500)
    expect(beacons).toHaveLength(0)
    // The choice is remembered, and can be changed from the footer.
    await expect(banner).toBeHidden()
    await page.getByRole("button", { name: "Cookie settings" }).click()
    await expect(page.getByRole("checkbox", { name: /Analytics/ })).not.toBeChecked()
  })

  test("accepting sends a first-party page view to this site only", async ({ page }) => {
    // Chromium doesn't expose sendBeacon bodies to Playwright; use the fetch fallback for this check.
    await page.addInitScript(() => { Object.defineProperty(Navigator.prototype, "sendBeacon", { value: undefined, configurable: true }) })
    // Answer the beacon here so test visits are never recorded in the development database.
    await page.route("**/api/analytics", (route) => route.fulfill({ status: 204 }))
    const external: string[] = []
    page.on("request", (r) => {
      const u = new URL(r.url())
      if (u.hostname !== "localhost" && u.hostname !== "127.0.0.1") external.push(r.url())
    })
    await page.goto("/about")
    const beacon = page.waitForRequest((r) => r.url().endsWith("/api/analytics") && r.method() === "POST")
    await page.getByRole("button", { name: "Accept optional cookies" }).click()
    const req = await beacon
    expect(JSON.parse(req.postData() ?? "{}")).toMatchObject({ event: "page_view", path: "/about" })
    expect(external).toHaveLength(0)
  })

  test("the banner has no accessibility violations", async ({ page }) => {
    await page.goto("/")
    await expect(page.getByRole("region", { name: "Cookies on this website" })).toBeVisible()
    const results = await new AxeBuilder({ page }).include("[aria-labelledby=consent-title]").withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"]).analyze()
    expect(results.violations).toEqual([])
  })
})

test.describe("analytics relay", () => {
  test("ignores cross-site requests and unknown events, and never caches", async ({ request }) => {
    const cross = await request.post("/api/analytics", { data: { event: "page_view", path: "/" }, headers: { Origin: "https://attacker.example", "Sec-Fetch-Site": "cross-site" } })
    expect(cross.status()).toBe(204)
    expect(cross.headers()["cache-control"]).toContain("no-store")
    expect((await request.post("/api/analytics", { data: { event: "keystroke", path: "/" } })).status()).toBe(204)
  })
})

test.describe("newsletter links", () => {
  test("token pages are noindex, no-store and need a button press", async ({ request, page }) => {
    for (const step of ["confirm", "preferences", "unsubscribe"]) {
      const res = await request.get(`/newsletter/${step}?token=${"a".repeat(48)}`)
      expect(res.status(), step).toBe(200)
      expect(res.headers()["x-robots-tag"]).toContain("noindex")
      expect(res.headers()["cache-control"]).toContain("no-store")
      expect(res.headers()["referrer-policy"]).toBe("no-referrer")
    }
    // Opening an unsubscribe link does nothing until the visitor confirms.
    await page.goto(`/newsletter/unsubscribe?token=${"a".repeat(48)}`)
    await expect(page.getByRole("button", { name: "Unsubscribe" })).toBeVisible()
    await page.goto(`/newsletter/preferences?token=${"b".repeat(48)}`)
    await expect(page.getByText("This link is no longer valid")).toBeVisible()
  })
})
