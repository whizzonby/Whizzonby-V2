import AxeBuilder from "@axe-core/playwright"
import { expect, test, type Page } from "@playwright/test"
import { execFileSync } from "node:child_process"
import { existsSync } from "node:fs"
import path from "node:path"

/*
 * Sprint 4 procurement centre.
 *
 * Needs the API with the clearly labelled development fixtures:
 *   php artisan procurement:fixtures          (remove afterwards with --remove)
 * They publish [DEV FIXTURE] company facts, four documents (public, on request, on request with
 * email verification, internal only), a capability statement, supplier records and opportunities.
 * The tests also prove that internal records never reach public pages.
 */

const isMobile = (name: string) => name.startsWith("mobile")
const AXE_TAGS = ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"]

const API = (process.env.API_INTERNAL_URL ?? "http://127.0.0.1:8000").replace(/\/+$/, "")

interface PublishedLegal { legal_name?: string; company_number?: string; registered_office?: string; vat_number?: string }

/** The verified, published company facts, as the website receives them (Sprint 6: no hard-coded fixture values). */
async function publishedLegal(request: import("@playwright/test").APIRequestContext): Promise<PublishedLegal> {
  return ((await (await request.get(`${API}/api/v1/site/settings`)).json()) as { data: { legal: PublishedLegal } }).data.legal
}

const PAGES: Array<{ path: string; h1: string | RegExp | "legal_name" }> = [
  { path: "/procurement", h1: "A technology partner for complex procurement requirements." },
  // The supplier profile is headed with the verified legal name, whatever it currently is.
  { path: "/procurement/supplier-profile", h1: "legal_name" },
  { path: "/procurement/capabilities", h1: "What we can deliver" },
  { path: "/procurement/documents", h1: "Procurement documents" },
  { path: "/procurement/compliance", h1: "How we protect information and build quality in" },
  { path: "/procurement/tender-collaboration", h1: "Engineering partnerships for complex technology opportunities." },
  { path: "/procurement/enquiry", h1: "Discuss a procurement requirement" },
  { path: "/procurement/document-request", h1: "Request a document" },
]

/** Values that exist only in internal records. None may appear on any public page. */
const INTERNAL_VALUES = [
  "Internal pricing model", // internal-only document
  "FIXTURE-POLICY-1", // insurance policy reference
  "Case management system replacement", // tender opportunity
  "Programme monitoring platform",
  "International supplier portal", // registration still in preparation
  "Cloud architect qualification", // individual qualification, not a company credential
  "ada.fixture@example.test", // requester personal data
]

test.beforeAll(async ({ request }) => {
  const res = await request.get("/procurement/documents")
  expect(res.status(), "Create the fixtures first: php artisan procurement:fixtures").toBe(200)
})

async function axe(page: Page) {
  const results = await new AxeBuilder({ page }).withTags(AXE_TAGS).analyze()
  expect(results.violations.map((v) => `${v.id}: ${v.nodes.length}`)).toEqual([])
}

/** Runs PHP in the backend through tinker and returns the last word it printed. */
function backend(code: string): string {
  const herd = path.join(process.env.USERPROFILE ?? "", ".config/herd/bin/php83/php.exe")
  const php = process.env.PHP_BIN ?? (existsSync(herd) ? herd : "php")
  const out = execFileSync(php, ["artisan", "tinker", `--execute=${code}`], { cwd: path.resolve(__dirname, "../../../backend"), encoding: "utf8" })
  return out.trim().split(/\s+/).pop() ?? ""
}

/**
 * Submits and approves a document request through the real service, exactly as a visitor and
 * the admin "Approve" action would, and returns the raw access token (shown only once).
 * With revoke, the approved request is then revoked.
 */
function issueAccessToken(slug: string, { revoke = false } = {}): string {
  const doc = `App\\Modules\\Procurement\\Models\\ProcurementDocument::where("slug","${slug}")->firstOrFail()`
  const actor = `App\\Modules\\Identity\\Models\\User::role("super-administrator")->orderBy("id")->firstOrFail()`
  const code = [
    `$s = app(App\\Modules\\Procurement\\DocumentRequestService::class); $a = ${actor}; auth()->setUser($a);`,
    `$r = $s->submit(${doc}, ["full_name" => "[DEV FIXTURE] E2E Requester", "email" => "e2e-${Date.now()}-${Math.random().toString(36).slice(2, 8)}@example.test",`,
    `"organisation" => "[DEV FIXTURE] E2E Org", "purpose" => "[DEV FIXTURE] Automated end-to-end test of secure document access."], "e2e")["request"];`,
    `$t = $s->approve($r, $a, "E2E", 1, 3);`,
    revoke ? `$s->revoke($r->refresh(), $a, "E2E revocation");` : "",
    `echo $t;`,
  ].join(" ")
  const token = backend(code)
  expect(token).toMatch(/^[A-Za-z0-9]{64}$/)
  return token
}

test.describe("procurement pages", () => {
  for (const { path: url, h1 } of PAGES) {
    test(`${url} renders with one h1, a canonical URL and no internal records`, async ({ page, request }) => {
      const res = await page.goto(url)
      expect(res?.status()).toBe(200)
      await expect(page.locator("h1")).toHaveCount(1)
      const expected = h1 === "legal_name" ? (await publishedLegal(request)).legal_name : h1
      expect(expected, "a verified, published legal name is needed for the supplier profile").toBeTruthy()
      await expect(page.locator("h1")).toHaveText(expected as string | RegExp)
      await expect(page.locator('link[rel="canonical"]')).toHaveAttribute("href", new RegExp(`${url.replace(/\//g, "\\/")}$`))
      const text = await page.locator("body").innerText()
      for (const value of INTERNAL_VALUES) expect(text, `internal value leaked on ${url}`).not.toContain(value)
    })
  }

  test("landing page links to each section and the procurement enquiry", async ({ page }) => {
    await page.goto("/procurement")
    const main = page.locator("main")
    for (const href of ["/procurement/supplier-profile", "/procurement/documents", "/procurement/compliance", "/procurement/enquiry", "/procurement/capabilities"]) {
      await expect(main.locator(`a[href="${href}"]`).first()).toBeVisible()
    }
    await expect(main.getByRole("link", { name: /discuss a procurement requirement/i }).first()).toBeVisible()
  })

  test("supplier profile shows only verified, published facts and separates credentials from qualifications", async ({ page, request }) => {
    await page.goto("/procurement/supplier-profile")
    const legal = await publishedLegal(request)
    // The company number appears exactly when it is verified and published.
    if (legal.company_number) await expect(page.getByRole("main").getByText(legal.company_number).first()).toBeVisible()
    else await expect(page.getByRole("main").getByText(/Company number/)).toHaveCount(0)
    await expect(page.getByText("[DEV FIXTURE] Example supplier register")).toBeVisible()
    await expect(page.getByText("[DEV FIXTURE] Example security certification")).toBeVisible()
    // The structured data never claims certifications or endorsements.
    const ld = await page.locator('script[type="application/ld+json"]').allInnerTexts()
    expect(ld.join(" ")).not.toMatch(/hasCredential|award|aggregateRating|memberOf/i)
  })

  test("capability statement is offered only while an approved one is published", async ({ page, request }) => {
    const overview = (await (await request.get(`${API}/api/v1/procurement/overview`)).json()) as { data: { capability_statement: { title: string } | null } }
    await page.goto("/procurement")
    const statement = overview.data.capability_statement
    // A statement is withdrawn automatically when the company facts it was generated from change.
    if (statement) await expect(page.getByText(statement.title).first()).toBeVisible()
    else await expect(page.getByText(/Capability Statement/i)).toHaveCount(0)
  })
})

test.describe("document library and downloads", () => {
  test("lists public and on-request documents with metadata; internal documents never appear", async ({ page }) => {
    await page.goto("/procurement/documents")
    const pub = page.getByRole("listitem").filter({ hasText: "[DEV FIXTURE] Information security policy" })
    await expect(pub.getByText("Public download")).toBeVisible()
    await expect(pub.getByRole("link", { name: /download \[DEV FIXTURE\] Information security policy/i })).toBeVisible()

    const restricted = page.getByRole("listitem").filter({ hasText: "[DEV FIXTURE] Data protection policy" })
    await expect(restricted.getByText("Available on request")).toBeVisible()
    await expect(restricted.getByRole("link", { name: /download/i })).toHaveCount(0)
    await expect(restricted.getByRole("link", { name: /request/i })).toHaveAttribute("href", "/procurement/document-request?document=fixture-data-protection-policy")

    await expect(page.getByText("Internal pricing model")).toHaveCount(0)
  })

  test("public download streams a PDF; restricted and internal files have no download route", async ({ request }) => {
    const ok = await request.get("/procurement/documents/fixture-information-security-policy/download", { maxRedirects: 0 })
    expect(ok.status()).toBe(200)
    expect(ok.headers()["content-type"]).toBe("application/pdf")
    expect(ok.headers()["x-content-type-options"]).toBe("nosniff")
    expect((await ok.body()).subarray(0, 5).toString()).toBe("%PDF-")

    for (const slug of ["fixture-data-protection-policy", "fixture-internal-pricing-model", "does-not-exist", "..%2F..%2F.env"]) {
      const res = await request.get(`/procurement/documents/${slug}/download`, { maxRedirects: 0 })
      expect(res.status(), slug).toBe(404)
    }
  })

  test("the public API never exposes internal documents, storage paths or tokens", async ({ request }) => {
    const api = (process.env.API_INTERNAL_URL ?? "http://127.0.0.1:8000").replace(/\/+$/, "")
    const body = await (await request.get(`${api}/api/v1/procurement/documents`)).text()
    expect(body).toContain("fixture-information-security-policy")
    expect(body).not.toContain("fixture-internal-pricing-model")
    expect(body).not.toMatch(/"(path|disk|checksum|storage_key|token_hash|approved_by|owner_id)"/)
  })
})

test.describe("restricted document requests", () => {
  test("preselects the document and shows accessible errors", async ({ page }) => {
    await page.goto("/procurement/document-request?document=fixture-data-protection-policy")
    await expect(page.getByLabel("Document", { exact: true })).toHaveValue("fixture-data-protection-policy")
    // Public and internal documents can't be requested.
    const options = await page.getByLabel("Document", { exact: true }).locator("option").allInnerTexts()
    expect(options.join(" ")).not.toMatch(/Internal pricing model|Information security policy/)

    await page.getByRole("button", { name: "Request document" }).click()
    const summary = page.getByRole("alert").first()
    await expect(summary).toBeVisible()
    await expect(page.getByLabel("Full name")).toHaveAttribute("aria-invalid", "true")
    await expect(page.getByLabel("Work email address")).toHaveAttribute("aria-invalid", "true")
    await axe(page)
  })

  test("submits a request and shows a reference without granting access", async ({ page }, info) => {
    test.skip(isMobile(info.project.name), "Runs once, on the desktop project")
    await page.goto("/procurement/document-request?document=fixture-data-protection-policy")
    await page.getByLabel("Full name").fill("[DEV FIXTURE] Playwright Requester")
    await page.getByLabel("Work email address").fill(`playwright-${Date.now()}@example.test`)
    await page.getByLabel("Organisation", { exact: true }).fill("[DEV FIXTURE] Playwright Org")
    await page.getByLabel("Why do you need this document?").fill("[DEV FIXTURE] Supplier due diligence for an automated test.")
    await page.getByLabel("I understand how my information will be used.").check()
    // Anti-spam: the form rejects submissions made faster than a person could type.
    await page.waitForTimeout(3500)
    await page.getByRole("button", { name: "Request document" }).click()
    // Filter by text: the dev server adds its own role="status" indicator.
    await expect(page.getByRole("status").filter({ hasText: "Your reference is" })).toContainText(/Your reference is DR-[A-Z0-9]{8}/)
    await expect(page.locator('a[href*="/procurement/access/"]')).toHaveCount(0)
  })
})

test.describe("secure document delivery", () => {
  test("an approved link shows the document privately and downloads it", async ({ page }, info) => {
    test.skip(isMobile(info.project.name), "Runs once, on the desktop project")
    const token = issueAccessToken("fixture-data-protection-policy")
    const res = await page.goto(`/procurement/access/${token}`)
    expect(res?.status()).toBe(200)
    expect(res?.headers()["cache-control"]).toContain("no-store")
    expect(res?.headers()["x-robots-tag"]).toContain("noindex")
    expect(res?.headers()["referrer-policy"]).toBe("no-referrer")
    await expect(page.locator('meta[property="og:title"]')).toHaveCount(0)
    await expect(page.locator("h1")).toHaveText("[DEV FIXTURE] Data protection policy")
    await expect(page.getByText("Downloads remaining")).toBeVisible()
    await axe(page)

    const file = await page.request.get(`/procurement/access/${token}/download`, { maxRedirects: 0 })
    expect(file.status()).toBe(200)
    expect(file.headers()["content-type"]).toBe("application/pdf")
    expect(file.headers()["cache-control"]).toContain("no-store")
    expect((await file.body()).subarray(0, 5).toString()).toBe("%PDF-")
    // The download is recorded against the grant.
    const downloads = backend(`echo App\\Modules\\Procurement\\Models\\AccessGrant::where("token_hash", hash("sha256", "${token}"))->firstOrFail()->downloads()->count();`)
    expect(Number(downloads)).toBeGreaterThanOrEqual(1)
  })

  test("guessed, malformed and revoked links return a real 404", async ({ request }, info) => {
    test.skip(isMobile(info.project.name), "Runs once, on the desktop project")
    const revoked = issueAccessToken("fixture-data-protection-policy", { revoke: true })
    const guessed = "A".repeat(64)
    for (const token of [guessed, "short", revoked]) {
      const res = await request.get(`/procurement/access/${token}`, { maxRedirects: 0 })
      expect(res.status(), token.slice(0, 8)).toBe(404)
      expect(res.headers()["cache-control"]).toContain("no-store")
      expect(res.headers()["x-robots-tag"]).toContain("noindex")
      const file = await request.get(`/procurement/access/${token}/download`, { maxRedirects: 0 })
      expect([303, 404]).toContain(file.status())
      expect(file.headers()["content-type"] ?? "").not.toContain("application/pdf")
    }
  })

  test("a document that needs email verification can't be downloaded until the code is confirmed", async ({ page }, info) => {
    test.skip(isMobile(info.project.name), "Runs once, on the desktop project")
    const token = issueAccessToken("fixture-business-continuity-plan")
    await page.goto(`/procurement/access/${token}`)
    await expect(page.getByRole("heading", { name: "Confirm your email address" })).toBeVisible()
    await expect(page.getByRole("link", { name: /download the document/i })).toHaveCount(0)
    const file = await page.request.get(`/procurement/access/${token}/download`, { maxRedirects: 0 })
    expect(file.status()).toBe(303)
  })
})

test.describe("procurement enquiry", () => {
  test("shows accessible field errors and keeps entered values", async ({ page }) => {
    await page.goto("/procurement/enquiry")
    await page.getByLabel("Full name").fill("[DEV FIXTURE] Buyer")
    await page.getByLabel("Estimated value").fill("abc")
    await page.getByRole("button", { name: "Send procurement enquiry" }).click()
    await expect(page.getByRole("alert").first()).toBeVisible()
    await expect(page.getByLabel("Full name")).toHaveValue("[DEV FIXTURE] Buyer")
    await expect(page.getByLabel("Work email address")).toHaveAttribute("aria-invalid", "true")
    await axe(page)
  })

  test("submits and shows a reference", async ({ page }, info) => {
    test.skip(isMobile(info.project.name), "Runs once, on the desktop project")
    await page.goto("/procurement/enquiry")
    await page.getByLabel("Full name").fill("[DEV FIXTURE] Playwright Buyer")
    await page.getByLabel("Work email address").fill(`buyer-${Date.now()}@example.test`)
    await page.getByLabel("Organisation", { exact: true }).fill("[DEV FIXTURE] Example Council")
    await page.getByLabel("Type of organisation").selectOption({ index: 1 })
    await page.getByLabel("Country", { exact: true }).selectOption("GB")
    await page.getByLabel("What is your enquiry about?").selectOption({ index: 1 })
    await page.getByLabel("Describe the requirement").fill("[DEV FIXTURE] Automated test enquiry about a case management replacement.")
    await page.getByLabel("Estimated value").fill("250000")
    await page.locator("select[name=currency]").selectOption("GBP")
    await page.getByLabel("I understand how my information will be used.").check()
    await page.waitForTimeout(3500)
    await page.getByRole("button", { name: "Send procurement enquiry" }).click()
    await expect(page.getByRole("status").filter({ hasText: "Your reference is" })).toContainText(/Your reference is [A-Z0-9-]+/)
  })
})

test.describe("procurement navigation", () => {
  test("desktop menu lists the procurement sections and opens with the keyboard", async ({ page }, info) => {
    test.skip(isMobile(info.project.name), "Desktop navigation")
    await page.goto("/")
    const trigger = page.getByRole("navigation", { name: /main/i }).getByRole("button", { name: "Procurement" })
    await trigger.focus()
    await page.keyboard.press("Enter")
    for (const label of ["Supplier profile", "Document library", "Compliance & assurance", "Procurement enquiry"]) {
      await expect(page.getByRole("link", { name: label })).toBeVisible()
    }
    await page.keyboard.press("Escape")
    await expect(trigger).toBeFocused()
  })

  test("mobile menu includes the procurement section", async ({ page }, info) => {
    test.skip(!isMobile(info.project.name), "Mobile navigation")
    await page.goto("/")
    await page.getByRole("button", { name: /open menu|menu/i }).first().click()
    const dialog = page.getByRole("dialog")
    await dialog.getByRole("button", { name: "Procurement" }).click()
    await expect(dialog.getByRole("link", { name: "Document library" })).toBeVisible()
  })

  test("footer and relevant industry pages link to procurement", async ({ page }) => {
    await page.goto("/")
    await expect(page.locator('footer a[href="/procurement"]')).toHaveCount(1)
    await page.goto("/industries/government-public-sector")
    await expect(page.locator('main a[href^="/procurement"]').first()).toBeVisible()
  })

  test("sitemap entries list procurement pages but never utility or access routes", async ({ request }) => {
    // The XML sitemap is empty outside an indexable production build; its content routes come from this API list.
    const api = (process.env.API_INTERNAL_URL ?? "http://127.0.0.1:8000").replace(/\/+$/, "")
    const paths = ((await (await request.get(`${api}/api/v1/site/sitemap`)).json()).data as { path: string }[]).map((e) => e.path)
    expect(paths).toEqual(expect.arrayContaining(["/procurement", "/procurement/documents", "/procurement/supplier-profile", "/procurement/compliance"]))
    expect(paths.some((p) => p.startsWith("/procurement/access") || p.startsWith("/procurement/document-request"))).toBe(false)
  })
})

test.describe("procurement accessibility and layout", () => {
  for (const { path: url } of PAGES) {
    test(`no detectable axe violations on ${url}`, async ({ page }) => {
      await page.goto(url)
      await axe(page)
    })
  }

  test("no horizontal scrolling at 320px on procurement pages", async ({ page }, info) => {
    test.skip(isMobile(info.project.name), "Runs once, at 320px")
    await page.setViewportSize({ width: 320, height: 800 })
    for (const { path: url } of PAGES) {
      await page.goto(url)
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)
      expect(overflow, url).toBeLessThanOrEqual(0)
    }
  })

  test("document access status is conveyed in text, not colour alone", async ({ page }) => {
    await page.goto("/procurement/documents")
    await expect(page.getByText("Public download").first()).toBeVisible()
    await expect(page.getByText("Available on request").first()).toBeVisible()
  })
})
