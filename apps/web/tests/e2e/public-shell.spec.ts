import AxeBuilder from "@axe-core/playwright"
import { expect, test } from "@playwright/test"

const isMobile = (name: string) => name.startsWith("mobile")

test.describe("public website shell", () => {
  test("renders the homepage preview with header, main landmark and footer", async ({ page }) => {
    await page.goto("/")
    await expect(page).toHaveTitle(/Technology Consulting & Engineering \| Whizzonby/)
    await expect(page.getByRole("banner")).toBeVisible()
    await expect(page.getByRole("main")).toBeVisible()
    await expect(page.getByRole("contentinfo")).toBeVisible()
    await expect(page.getByRole("heading", { level: 1 })).toHaveText("Technology that solves complex challenges.")
    await expect(page.getByRole("heading", { level: 1 })).toHaveCount(1)
  })

  test("is noindex outside production", async ({ page, request }) => {
    await page.goto("/")
    await expect(page.locator('meta[name="robots"]')).toHaveAttribute("content", /noindex/)
    const robots = await (await request.get("/robots.txt")).text()
    expect(robots).toContain("Disallow: /")
  })

  test("sends security headers", async ({ request }) => {
    const res = await request.get("/")
    const h = res.headers()
    expect(h["content-security-policy"]).toContain("frame-ancestors 'none'")
    expect(h["x-content-type-options"]).toBe("nosniff")
    expect(h["x-frame-options"]).toBe("DENY")
    expect(h["x-powered-by"]).toBeUndefined()
  })

  test("never publishes unverified company information", async ({ page }) => {
    await page.goto("/")
    const footer = page.getByRole("contentinfo")
    // Dev seed contains an unverified tagline and positioning. Neither may appear.
    await expect(page.getByText("Engineering Technology. Delivering Impact.")).toHaveCount(0)
    await expect(footer.getByText(/Company number|Registered office|VAT/)).toHaveCount(0)
    await expect(footer.locator("a[href^='mailto:'], a[href^='tel:']")).toHaveCount(0)
  })

  test("never links to unpublished pages", async ({ page }) => {
    await page.goto("/")
    await expect(page.getByRole("link", { name: /\[DEV\] Sample page/ })).toHaveCount(0)
  })

  test("returns a styled 404 for unknown routes", async ({ page }) => {
    const res = await page.goto("/this-page-does-not-exist")
    expect(res?.status()).toBe(404)
    await expect(page.getByRole("heading", { name: "Page not found" })).toBeVisible()
  })
})

test.describe("keyboard accessibility", () => {
  test("skip link is the first tab stop and moves focus to main content", async ({ page }) => {
    await page.goto("/")
    await page.keyboard.press("Tab")
    const skip = page.getByRole("link", { name: "Skip to main content" })
    await expect(skip).toBeFocused()
    await expect(skip).toBeVisible()
    await page.keyboard.press("Enter")
    await expect(page.locator("#main-content")).toBeFocused()
  })

  test("desktop mega menu opens and is navigable with the keyboard", async ({ page }, info) => {
    test.skip(isMobile(info.project.name), "Desktop navigation only")
    await page.goto("/")
    const nav = page.getByRole("navigation", { name: "Main" })
    const trigger = nav.getByRole("button", { name: "[DEV] Design system" })
    await trigger.focus()
    await page.keyboard.press("Enter")
    await expect(trigger).toHaveAttribute("aria-expanded", "true")
    await expect(page.getByRole("link", { name: "Typography" })).toBeVisible()
    await page.keyboard.press("Escape")
    await expect(trigger).toHaveAttribute("aria-expanded", "false")
  })
})

test.describe("responsive navigation", () => {
  test("mobile menu opens as a dialog, traps focus, expands sections and closes with Escape", async ({ page }, info) => {
    test.skip(!isMobile(info.project.name), "Mobile navigation only")
    await page.goto("/")
    const open = page.getByRole("button", { name: "Open menu" })
    await expect(open).toBeVisible()
    await open.click()

    const dialog = page.getByRole("dialog")
    await expect(dialog).toBeVisible()
    await dialog.getByRole("button", { name: "[DEV] Design system" }).click()
    await expect(dialog.getByRole("link", { name: "Forms" })).toBeVisible()

    await page.keyboard.press("Escape")
    await expect(dialog).toBeHidden()
    await expect(open).toBeFocused()
  })

  test("mobile menu closes after navigating", async ({ page }, info) => {
    test.skip(!isMobile(info.project.name), "Mobile navigation only")
    await page.goto("/")
    await page.getByRole("button", { name: "Open menu" }).click()
    await page.getByRole("dialog").getByRole("button", { name: "[DEV] Design system" }).click()
    await page.getByRole("dialog").getByRole("link", { name: "All [dev] design system" }).click()
    await expect(page).toHaveURL(/\/dev\/components/)
    await expect(page.getByRole("dialog")).toBeHidden()
  })

  for (const width of [320, 375, 390, 768, 1024, 1280, 1440, 1920]) {
    test(`no horizontal scrolling at ${width}px`, async ({ page }, info) => {
      test.skip(isMobile(info.project.name), "Viewport sweep runs once, on desktop project")
      await page.setViewportSize({ width, height: 900 })
      for (const path of ["/", "/dev/components"]) {
        await page.goto(path)
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)
        expect(overflow, `${path} overflows by ${overflow}px at ${width}px`).toBeLessThanOrEqual(0)
      }
    })
  }
})

test.describe("automated accessibility (axe, WCAG 2.2 A/AA rules)", () => {
  for (const path of ["/", "/dev/components", "/this-page-does-not-exist"]) {
    test(`no detectable violations on ${path}`, async ({ page }) => {
      await page.goto(path)
      const results = await new AxeBuilder({ page })
        .withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"])
        .analyze()
      expect(results.violations.map((v) => `${v.id}: ${v.help} (${v.nodes.length})`)).toEqual([])
    })
  }
})
