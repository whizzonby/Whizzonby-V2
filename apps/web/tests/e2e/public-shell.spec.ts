import AxeBuilder from "@axe-core/playwright"
import { expect, test, type Page } from "@playwright/test"

/*
 * End-to-end tests for the public website (Sprint 2). They need the API running with
 * ContentSeeder data (php artisan db:seed --class=DevelopmentSeeder).
 */

const isMobile = (name: string) => name.startsWith("mobile")

const PAGES = [
  { path: "/", h1: "Technology that solves complex challenges." },
  { path: "/about", h1: "An engineering-led technology company" },
  { path: "/services", h1: "Technology capabilities across the full lifecycle" },
  { path: "/services/software-engineering", h1: "Custom software, designed to be owned for years" },
  { path: "/services/mobile-app-development", h1: "Mobile applications that people return to" },
  { path: "/services/cloud-devops", h1: "Infrastructure that is reproducible, observable and secure" },
  { path: "/services/cybersecurity", h1: "Practical security for the systems you build and run" },
  { path: "/services/ai-data", h1: "Applied AI and data, with people kept in control" },
  { path: "/services/digital-transformation", h1: "Modernising how services are delivered, one step at a time" },
  { path: "/services/managed-services", h1: "Ongoing care for the applications and infrastructure you rely on" },
  { path: "/our-approach", h1: "How we deliver technology projects" },
  { path: "/partnerships", h1: "Working with other organisations to deliver technology" },
  { path: "/contact", h1: "Let's discuss your technology requirements." },
  // Sprint 3: industry pages (seeded, published, capability-oriented copy)
  { path: "/industries", h1: "Technology solutions for complex organisational needs." },
  { path: "/industries/government-public-sector", h1: "Dependable digital services for public organisations" },
  { path: "/industries/financial-services", h1: "Secure engineering for financial technology" },
  { path: "/industries/transport-logistics", h1: "Coordination technology for transport and logistics operations" },
]

test.describe("public pages", () => {
  for (const { path, h1 } of PAGES) {
    test(`${path} renders with one h1, landmarks and metadata`, async ({ page }) => {
      const res = await page.goto(path)
      expect(res?.status()).toBe(200)
      await expect(page.getByRole("heading", { level: 1 })).toHaveText(h1)
      await expect(page.getByRole("heading", { level: 1 })).toHaveCount(1)
      await expect(page.getByRole("banner")).toBeVisible()
      await expect(page.getByRole("main")).toBeVisible()
      await expect(page.getByRole("contentinfo")).toBeVisible()
      await expect(page.locator('link[rel="canonical"]')).toHaveAttribute("href", path === "/" ? /^https?:\/\/[^/]+\/?$/ : new RegExp(`${path}$`))
      await expect(page.locator('meta[name="description"]')).toHaveAttribute("content", /.{40,}/)
    })
  }

  test("unknown and unpublished routes return 404", async ({ page }) => {
    test.setTimeout(90_000) // several routes, each possibly compiled on first visit by the dev server
    // Draft portfolio candidates and unknown records must 404 (Sprint 3).
    for (const path of ["/services/not-a-service", "/privacy", "/does-not-exist", "/industries/not-a-sector", "/our-work/udo-wedding", "/our-work/whizziq", "/case-studies/not-real", "/products/not-real"]) {
      const res = await page.goto(path)
      // With Cache Components the first request for a never-seen dynamic path streams the shell, so
      // it may be a "soft 404": status 200, the not-found page and noindex (Next.js 16 docs, loading.js
      // "Status codes"). It must never show content, and the next request must be a real 404.
      if (res?.status() !== 404) {
        expect(res?.status(), path).toBe(200)
        await expect(page.getByRole("heading", { name: "Page not found" }), path).toBeVisible()
        await expect(page.locator('meta[name="robots"][content*="noindex"]').first(), path).toBeAttached()
        expect((await page.goto(path))?.status(), `${path} (second request)`).toBe(404)
      }
    }
  })

  test("service pages expose Service, FAQ and breadcrumb structured data", async ({ page }) => {
    await page.goto("/services/cloud-devops")
    const types = await page.locator('script[type="application/ld+json"]').evaluateAll((els) => els.map((e) => JSON.parse(e.textContent ?? "{}")["@type"]))
    expect(types).toEqual(expect.arrayContaining(["Service", "FAQPage", "BreadcrumbList"]))
  })

  test("never publishes unverified company information or fake proof", async ({ page, request }) => {
    // Company facts may appear only when they are verified and published (read from the API the
    // website uses), never hard-coded or guessed.
    const api = (process.env.API_INTERNAL_URL ?? "http://127.0.0.1:8000").replace(/\/+$/, "")
    const settings = ((await (await request.get(`${api}/api/v1/site/settings`)).json()) as {
      data: { legal: Record<string, string | undefined>; contact: Record<string, unknown> }
    }).data
    await page.goto("/")
    const text = await page.locator("body").innerText()
    const footer = await page.getByRole("contentinfo").innerText()
    for (const [label, key] of [["Company number", "company_number"], ["Registered office", "registered_office"], ["VAT ", "vat_number"]] as const) {
      if (settings.legal[key]) expect(footer).toContain(label)
      else expect(footer, `${label} shown without a verified, published value`).not.toContain(label)
    }
    if (settings.legal.company_number) expect(footer).toContain(settings.legal.company_number)
    expect(text).not.toMatch(/award-winning|trusted by|world-leading|ISO 27001 certified|Cyber Essentials certified/i)
    // Contact links appear only for verified, published contact details.
    const published = JSON.stringify(settings.contact)
    for (const href of await page.getByRole("contentinfo").locator("a[href^='mailto:'], a[href^='tel:']").evaluateAll((els) => els.map((e) => e.getAttribute("href") ?? ""))) {
      expect(published).toContain(href.replace(/^mailto:|^tel:/, ""))
    }
  })

  test("is noindex outside production and sends security headers", async ({ page, request }) => {
    await page.goto("/")
    await expect(page.locator('meta[name="robots"]')).toHaveAttribute("content", /noindex/)
    const h = (await request.get("/")).headers()
    expect(h["content-security-policy"]).toContain("frame-ancestors 'none'")
    expect(h["x-frame-options"]).toBe("DENY")
  })
})

test.describe("internal links", () => {
  test("no broken internal links on any public page", async ({ page, request }, info) => {
    test.skip(isMobile(info.project.name), "Link crawl runs once, on the desktop project")
    // Sprint 3 added industry and portfolio pages; the dev server compiles each on first visit.
    test.setTimeout(420_000)
    const found = new Set<string>()
    for (const { path } of PAGES) {
      await page.goto(path)
      const hrefs = await page.locator("a[href^='/']").evaluateAll((as) => as.map((a) => (a as HTMLAnchorElement).getAttribute("href") ?? ""))
      hrefs.forEach((h) => found.add(h.split("#")[0] || "/"))
    }
    const broken: string[] = []
    for (const href of found) {
      const res = await request.get(href)
      if (res.status() !== 200) broken.push(`${href} → ${res.status()}`)
    }
    expect(broken).toEqual([])
    expect(found.size).toBeGreaterThan(15)
  })
})

test.describe("navigation", () => {
  test("desktop mega menu opens with the keyboard and lists all services", async ({ page }, info) => {
    test.skip(isMobile(info.project.name), "Desktop only")
    await page.goto("/")
    const trigger = page.getByRole("navigation", { name: "Main" }).getByRole("button", { name: "Services" })
    await trigger.focus()
    await page.keyboard.press("Enter")
    await expect(trigger).toHaveAttribute("aria-expanded", "true")
    for (const name of ["Software Engineering", "Cybersecurity", "Managed Technical Services"]) {
      await expect(page.getByRole("link", { name: new RegExp(name) }).first()).toBeVisible()
    }
    await page.keyboard.press("Escape")
    await expect(trigger).toHaveAttribute("aria-expanded", "false")
    await expect(page.getByRole("banner").getByRole("link", { name: "Contact us" })).toBeVisible()
  })

  test("mobile menu: dialog, expandable sections, CTA, Escape returns focus", async ({ page }, info) => {
    test.skip(!isMobile(info.project.name), "Mobile only")
    await page.goto("/")
    const open = page.getByRole("button", { name: "Open menu" })
    await open.click()
    const dialog = page.getByRole("dialog")
    await expect(dialog).toBeVisible()
    await dialog.getByRole("button", { name: "Services" }).click()
    await expect(dialog.getByRole("link", { name: "Cybersecurity" })).toBeVisible()
    await expect(dialog.getByRole("link", { name: "Contact us" })).toBeVisible()
    await page.keyboard.press("Escape")
    await expect(dialog).toBeHidden()
    await expect(open).toBeFocused()
  })

  test("mobile menu closes after navigating", async ({ page }, info) => {
    test.skip(!isMobile(info.project.name), "Mobile only")
    await page.goto("/")
    await page.getByRole("button", { name: "Open menu" }).click()
    await page.getByRole("dialog").getByRole("button", { name: "Company" }).click()
    await page.getByRole("dialog").getByRole("link", { name: "Our approach" }).click()
    await expect(page).toHaveURL(/\/our-approach$/)
    await expect(page.getByRole("dialog")).toBeHidden()
  })

  test("skip link moves focus to main content", async ({ page }) => {
    await page.goto("/about")
    await page.keyboard.press("Tab")
    await expect(page.getByRole("link", { name: "Skip to main content" })).toBeFocused()
    await page.keyboard.press("Enter")
    await expect(page.locator("#main-content")).toBeFocused()
  })
})

async function fillValidEnquiry(page: Page, description: string) {
  await page.getByLabel("Full name").fill("[E2E] Test Person")
  await page.getByLabel("Email address").fill("e2e@example.test")
  await page.getByLabel("Country").selectOption("GB")
  await page.getByLabel(/Tell us about your project/).fill(description)
  await page.getByLabel("I understand how my information will be used.").check()
}

test.describe("contact form", () => {
  test("preselects a valid service from the query string and ignores invalid values", async ({ page }) => {
    await page.goto("/contact?service=cybersecurity")
    await expect(page.getByLabel("What is your enquiry about?")).toHaveValue("cybersecurity")
    await page.goto("/contact?service=not-real")
    await expect(page.getByLabel("What is your enquiry about?")).toHaveValue("")
    await page.goto("/contact?category=partnership")
    await expect(page.getByLabel("What is your enquiry about?")).toHaveValue("partnership")
  })

  test("shows accessible field errors and keeps entered values", async ({ page }) => {
    await page.goto("/contact")
    await page.getByLabel("Full name").fill("[E2E] Keep Me")
    await page.getByLabel("Email address").fill("not-an-email")
    await page.getByRole("button", { name: "Send enquiry" }).click()

    // Next.js also renders a route announcer with role="alert", so target the error summary by its text.
    const summary = page.getByRole("alert").filter({ hasText: "Please correct the highlighted fields." })
    await expect(summary).toBeVisible()
    const email = page.getByLabel("Email address")
    await expect(email).toHaveAttribute("aria-invalid", "true")
    await expect(email).toHaveAccessibleDescription(/Enter an email address in the correct format/)
    await expect(page.getByLabel("Full name")).toHaveValue("[E2E] Keep Me")
    await expect(page.getByLabel("What is your enquiry about?")).toHaveAttribute("aria-invalid", "true")
  })

  test("submits successfully and shows a reference", async ({ page }, info) => {
    test.skip(isMobile(info.project.name), "One real submission per run")
    await page.goto("/contact?service=cloud-devops")
    await fillValidEnquiry(page, `[E2E ${Date.now()}] We would like to discuss automating deployments for two applications.`)
    await page.waitForTimeout(3200) // realistic fill time; faster submissions are classified as spam
    const button = page.getByRole("button", { name: "Send enquiry" })
    await button.click()
    const heading = page.getByRole("heading", { name: "Thank you, your enquiry has been sent" })
    await expect(heading).toBeVisible({ timeout: 20_000 })
    await expect(heading).toBeFocused()
    await expect(page.getByText(/^WZ-[2-9A-HJ-NP-Z]{8}$/)).toBeVisible()
  })
})

test.describe("responsive layouts", () => {
  for (const width of [320, 375, 390, 768, 1024, 1280, 1440, 1920]) {
    test(`no horizontal scrolling at ${width}px`, async ({ page }, info) => {
      test.skip(isMobile(info.project.name), "Viewport sweep runs once, on the desktop project")
      test.setTimeout(120_000)
      await page.setViewportSize({ width, height: 900 })
      for (const { path } of PAGES) {
        await page.goto(path)
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)
        expect(overflow, `${path} overflows by ${overflow}px at ${width}px`).toBeLessThanOrEqual(0)
      }
    })
  }
})

test.describe("automated accessibility (axe, WCAG 2.2 A/AA rules)", () => {
  for (const { path } of [...PAGES, { path: "/dev/components" }, { path: "/does-not-exist" }]) {
    test(`no detectable violations on ${path}`, async ({ page }) => {
      await page.goto(path)
      const results = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"]).analyze()
      expect(results.violations.map((v) => `${v.id}: ${v.help} (${v.nodes.length}) ${v.nodes[0]?.target.join(" ")}`)).toEqual([])
    })
  }

  test("contact form errors pass axe", async ({ page }) => {
    await page.goto("/contact")
    await page.getByRole("button", { name: "Send enquiry" }).click()
    await expect(page.getByRole("alert").filter({ hasText: "highlighted" })).toBeVisible()
    const results = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"]).analyze()
    expect(results.violations.map((v) => `${v.id} ${v.nodes[0]?.target.join(" ")}`)).toEqual([])
  })
})
