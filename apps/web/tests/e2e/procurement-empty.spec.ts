import { expect, test } from "@playwright/test"

/*
 * Sprint 4 procurement centre with nothing verified or approved: the state of a fresh install
 * until the owner verifies company facts (run with `php artisan procurement:fixtures --remove`).
 * Skipped automatically while fixtures are loaded.
 */

test.beforeAll(async ({ request }) => {
  const res = await request.get("/procurement/documents")
  test.skip(res.status() === 200, "Procurement fixtures are loaded; run procurement:fixtures --remove for this spec")
})

test("pages that need verified or approved content return 404 instead of empty sections", async ({ request }) => {
  for (const path of ["/procurement/supplier-profile", "/procurement/documents", "/procurement/compliance", "/procurement/document-request"]) {
    expect((await request.get(path)).status(), path).toBe(404)
  }
  for (const path of ["/procurement", "/procurement/capabilities", "/procurement/tender-collaboration", "/procurement/enquiry"]) {
    expect((await request.get(path)).status(), path).toBe(200)
  }
})

test("the landing page omits unavailable sections and never offers a download", async ({ page }) => {
  await page.goto("/procurement")
  const main = page.locator("main")
  await expect(main.locator('a[href="/procurement/supplier-profile"]')).toHaveCount(0)
  await expect(main.locator('a[href="/procurement/documents"]')).toHaveCount(0)
  await expect(main.locator('a[href*="/download"]')).toHaveCount(0)
  await expect(main.getByText(/capability statement/i)).toHaveCount(0)
  // The enquiry route is always available.
  await expect(main.locator('a[href="/procurement/enquiry"]').first()).toBeVisible()
})

test("navigation drops sub-pages that have no content", async ({ request }) => {
  const api = (process.env.API_INTERNAL_URL ?? "http://127.0.0.1:8000").replace(/\/+$/, "")
  const header = (await (await request.get(`${api}/api/v1/site/navigation`)).json()).data.header as { label: string; href: string; children: { href: string }[] }[]
  const procurement = header.find((i) => i.href === "/procurement")
  expect(procurement).toBeDefined()
  const hrefs = procurement!.children.map((c) => c.href)
  expect(hrefs).toEqual(expect.arrayContaining(["/procurement", "/procurement/capabilities", "/procurement/tender-collaboration", "/procurement/enquiry"]))
  expect(hrefs).not.toContain("/procurement/supplier-profile")
  expect(hrefs).not.toContain("/procurement/documents")
  expect(hrefs).not.toContain("/procurement/compliance")
})
