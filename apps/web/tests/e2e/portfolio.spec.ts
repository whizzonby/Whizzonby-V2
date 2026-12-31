import AxeBuilder from "@axe-core/playwright"
import { expect, test, type Page } from "@playwright/test"
import { execFileSync } from "node:child_process"
import { existsSync } from "node:fs"
import path from "node:path"

/*
 * Sprint 3 portfolio, products, industries and previews.
 *
 * Needs the API with clearly labelled, published development fixtures:
 *   php artisan portfolio:fixtures --publish        (and --images for the preview tests)
 * Real portfolio candidates stay private drafts; tests also prove they never appear publicly.
 */

const isMobile = (name: string) => name.startsWith("mobile")
const AXE_TAGS = ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"]

const FIXTURE_PAGES = [
  "/our-work",
  "/our-work/dev-fixture-mobile",
  "/case-studies",
  "/case-studies/dev-fixture-case-study",
  "/products",
  "/products/dev-fixture-product",
  "/contact?project=dev-fixture-mobile&service=mobile-app-development",
]

test.beforeAll(async ({ request }) => {
  const res = await request.get("/our-work")
  expect(res.status(), "Publish the fixtures first: php artisan portfolio:fixtures --publish").toBe(200)
})

async function axe(page: Page) {
  const results = await new AxeBuilder({ page }).withTags(AXE_TAGS).analyze()
  expect(results.violations.map((v) => `${v.id}: ${v.nodes.length}`)).toEqual([])
}

/** Issues a preview token through the backend CLI, exactly as the admin "Preview" action does. */
function issuePreviewToken(slug: string | null): string {
  const herd = path.join(process.env.USERPROFILE ?? "", ".config/herd/bin/php83/php.exe")
  const php = process.env.PHP_BIN ?? (existsSync(herd) ? herd : "php")
  const target = slug ? `App\\Modules\\Portfolio\\Models\\Project::where("slug","${slug}")->firstOrFail()` : "null"
  const code = `echo App\\Modules\\Portfolio\\Models\\PreviewToken::issue(App\\Modules\\Identity\\Models\\User::role("super-administrator")->firstOrFail(), ${target});`
  const out = execFileSync(php, ["artisan", "tinker", `--execute=${code}`], { cwd: path.resolve(__dirname, "../../../backend"), encoding: "utf8" })
  const token = out.trim().split(/\s+/).pop() ?? ""
  expect(token).toMatch(/^[A-Za-z0-9]{64}$/)
  return token
}

test.describe("our work", () => {
  test("shows featured work, a filterable directory and labelled classifications", async ({ page }) => {
    await page.goto("/our-work")
    await expect(page.getByRole("heading", { level: 1 })).toHaveText("Engineering technology in practice.")
    await expect(page.getByRole("heading", { name: "Selected work" })).toBeVisible()
    await expect(page.getByRole("search", { name: /filter and search projects/i })).toBeVisible()
    await expect(page.getByRole("main").locator("span, p").filter({ hasText: /^(Project type: )?Research & Development$/ }).first()).toBeVisible()
  })

  test("filters and searches through shareable URLs, and offers a way back", async ({ page }) => {
    await page.goto("/our-work")
    const directory = page.locator("section", { has: page.getByRole("heading", { name: "All projects" }) })
    await page.getByLabel("Service", { exact: true }).selectOption("mobile-app-development")
    await page.getByRole("button", { name: "Apply filters" }).click()
    await expect(page).toHaveURL(/service=mobile-app-development/)
    await expect(directory.getByRole("link", { name: /\[DEV FIXTURE\] Mobile project/ })).toBeVisible()
    await expect(directory.getByRole("link", { name: /\[DEV FIXTURE\] Research project/ })).toHaveCount(0)
    // Filtered views are never indexable and canonicalise to the directory; metadata stays in <head>.
    await expect(page.locator('head link[rel="canonical"]')).toHaveAttribute("href", /\/our-work$/)
    await expect(page.locator('head meta[name="description"]')).toHaveCount(1)
    const res = await page.request.get("/our-work?service=mobile-app-development")
    expect(res.headers()["x-robots-tag"]).toContain("noindex")

    await page.goto("/our-work?q=nothing-matches-this")
    await expect(page.getByText("No projects match these filters.")).toBeVisible()
    await page.getByRole("link", { name: "Clear filters" }).first().click()
    await expect(page).toHaveURL(/\/our-work$/)
  })

  test("keeps private draft candidates out of every public view", async ({ page, request }) => {
    for (const q of ["udo", "whizziq", "remorant", "sentriq"]) {
      await page.goto(`/our-work?q=${q}`)
      await expect(page.getByText("No projects match these filters.")).toBeVisible()
    }
    const sitemap = await (await request.get("/sitemap.xml")).text()
    expect(sitemap).not.toMatch(/udo-wedding|whizziq|remorant|sentriq|mobility|vps-kit/)
  })

  test("redirects a project with a case study to its canonical case study", async ({ page }) => {
    // The first request for a path may stream the redirect (Cache Components); either way the
    // browser must end up on the canonical case study.
    await page.goto("/our-work/dev-fixture-platform")
    await page.waitForURL(/\/case-studies\/dev-fixture-case-study$/)
  })
})

test.describe("case studies, products and industries", () => {
  test("case study follows the technical template with Article data and a contextual CTA", async ({ page }) => {
    await page.goto("/case-studies/dev-fixture-case-study")
    for (const name of ["Purpose and context", "The problem to solve", "What was built", "How it fits together", "Decisions and trade-offs", "Have a similar technology challenge?"]) {
      await expect(page.getByRole("heading", { name })).toBeVisible()
    }
    await expect(page.getByText("Proposed, not yet implemented")).toBeVisible()
    const types = await page.locator('script[type="application/ld+json"]').evaluateAll((els) => els.map((e) => JSON.parse(e.textContent ?? "{}")["@type"]))
    expect(types).toEqual(expect.arrayContaining(["Article", "BreadcrumbList"]))
    await expect(page.getByRole("main").getByRole("link", { name: "Discuss your project" })).toHaveAttribute("href", /case_study=dev-fixture-case-study/)
  })

  test("product page uses SoftwareApplication data without invented ratings or prices", async ({ page }) => {
    await page.goto("/products/dev-fixture-product")
    const ld = await page.locator('script[type="application/ld+json"]').evaluateAll((els) => els.map((e) => JSON.parse(e.textContent ?? "{}")))
    const app = ld.find((d) => d["@type"] === "SoftwareApplication")
    expect(app).toBeTruthy()
    expect(app).not.toHaveProperty("aggregateRating")
    expect(app).not.toHaveProperty("offers")
    await expect(page.getByText("In development").first()).toBeVisible()
  })

  test("industry pages link from the homepage and carry sector context into enquiries", async ({ page }) => {
    await page.goto("/")
    // The dev server may compile the route on first visit: allow a generous navigation timeout.
    await Promise.all([
      page.waitForURL(/\/industries\/financial-services$/, { timeout: 30_000 }),
      page.getByRole("main").getByRole("link", { name: "Financial services", exact: true }).click(),
    ])
    await expect(page.getByRole("heading", { name: "Frequently asked questions" })).toBeVisible()
    await page.getByRole("button", { name: "Are you PCI DSS certified or regulated?" }).click()
    await expect(page.getByText(/do not hold PCI DSS certification/i)).toBeVisible()
    await expect(page.getByRole("link", { name: "Start an enquiry" })).toHaveAttribute("href", /industry=financial-services/)
  })

  test("homepage shows Technology in practice only with published featured projects", async ({ page }) => {
    await page.goto("/")
    await expect(page.getByRole("heading", { name: "Technology in practice." })).toBeVisible()
  })
})

test.describe("contextual enquiries", () => {
  test("shows validated context and ignores unpublished references", async ({ page }) => {
    await page.goto("/contact?project=dev-fixture-mobile&service=mobile-app-development")
    await expect(page.getByText("Your enquiry relates to")).toBeVisible()
    await expect(page.getByText("Project: [DEV FIXTURE] Mobile project")).toBeVisible()
    await expect(page.locator('input[name="context_project"]')).toHaveValue("dev-fixture-mobile")

    await page.goto("/contact?project=udo-wedding")
    await expect(page.getByText("Your enquiry relates to")).toHaveCount(0)
    await expect(page.locator('input[name="context_project"]')).toHaveCount(0)
  })
})

test.describe("secure draft previews", () => {
  test("renders a draft with a banner, private images and an accessible gallery", async ({ page }, info) => {
    test.skip(isMobile(info.project.name), "Runs once, on the desktop project")
    const token = issuePreviewToken("zero-to-production-vps-kit")
    const res = await page.goto(`/preview/${token}`)
    expect(res?.headers()["cache-control"]).toContain("no-store")
    expect(res?.headers()["x-robots-tag"]).toContain("noindex")
    await expect(page.getByText("Draft preview: not published and not visible to the public.")).toBeVisible()
    await expect(page.locator('meta[property="og:title"]')).toHaveCount(0)

    // Gallery: open, move with the keyboard, close with Escape and return focus.
    const thumb = page.getByRole("button", { name: /enlarge image 1 of/i })
    await thumb.click()
    const dialog = page.getByRole("dialog")
    await expect(dialog.getByText(/^1 of \d$/)).toBeVisible()
    await page.keyboard.press("ArrowRight")
    await expect(dialog.getByText(/^2 of \d$/)).toBeVisible()
    await page.keyboard.press("Escape")
    await expect(dialog).toBeHidden()
    await expect(thumb).toBeFocused()

    await axe(page)
    // The draft itself is still private.
    expect((await page.request.get("/our-work/zero-to-production-vps-kit")).status()).toBe(404)
  })

  test("previews the portfolio layout with every draft labelled", async ({ page }, info) => {
    test.skip(isMobile(info.project.name), "Runs once, on the desktop project")
    await page.goto(`/preview/${issuePreviewToken(null)}`)
    await expect(page.getByText(/Layout preview of all non-archived projects/)).toBeVisible()
    await expect(page.getByText("Publication status: Draft").first()).toBeVisible()
  })
})

test.describe("portfolio accessibility and layout", () => {
  for (const url of FIXTURE_PAGES) {
    test(`no detectable axe violations on ${url}`, async ({ page }) => {
      await page.goto(url)
      await axe(page)
    })
  }

  test("no horizontal scrolling at 320px on portfolio pages", async ({ page }, info) => {
    test.skip(isMobile(info.project.name), "Viewport sweep runs once, on the desktop project")
    await page.setViewportSize({ width: 320, height: 800 })
    for (const url of FIXTURE_PAGES) {
      await page.goto(url)
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)
      expect(overflow, url).toBeLessThanOrEqual(0)
    }
  })

  test("project statuses are not conveyed by colour alone", async ({ page }) => {
    await page.goto("/our-work")
    await expect(page.locator(".sr-only", { hasText: "Status:" }).first()).toBeAttached()
  })
})
