/**
 * Sprint 6 screenshot capture (development only). Writes to docs/screenshots/sprint-6/.
 *
 *   DEV_ADMIN_PASSWORD=... SITE_URL=http://localhost:3200 node scripts/capture-sprint6.mjs
 *
 * 1. Captures the marketing overview with no marketing records (fails if fixtures exist).
 * 2. Runs `php artisan marketing:fixtures` (labelled "[DEV FIXTURE]" records through the real
 *    workflows: sample articles, a published campaign page, readers, a delivery event, an
 *    attributed enquiry) and captures the admin screens and the public pages of Sprint 6 §59.
 * 3. Public pages are captured against a production build (SITE_URL) whose revalidation is wired,
 *    so fixtures appear immediately. Newsletter confirmation, preferences and unsubscribe pages are
 *    captured with a real token for a fixture address issued through the API (no email is sent:
 *    the development mailer only logs). Remove fixtures afterwards with
 *    `php artisan marketing:fixtures --remove`.
 * Signs in as the [DEV] Super Administrator; MFA secrets are masked; modals are cancelled.
 */
import { chromium } from "@playwright/test"
import { execFileSync } from "node:child_process"
import { createHmac } from "node:crypto"
import { existsSync, mkdirSync } from "node:fs"
import path from "node:path"
import { fileURLToPath } from "node:url"

const ADMIN = process.env.ADMIN_URL ?? "http://127.0.0.1:8000/admin"
const EMAIL = "super-administrator@example.test"
const PASSWORD = process.env.DEV_ADMIN_PASSWORD
if (!PASSWORD) throw new Error("Set DEV_ADMIN_PASSWORD to the development seed password")

const OUT = new URL("../../../docs/screenshots/sprint-6/", import.meta.url)
for (const sub of ["", "admin/", "mobile/", "public/"]) mkdirSync(fileURLToPath(new URL(sub, OUT)), { recursive: true })
const file = (name) => fileURLToPath(new URL(name, OUT))
const log = (...a) => console.log("[capture]", ...a)
const failures = []
const BACKEND = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../../backend")

function php() {
  const herd = path.join(process.env.USERPROFILE ?? "", ".config/herd/bin/php83/php.exe")
  return process.env.PHP_BIN ?? (existsSync(herd) ? herd : "php")
}
const artisan = (...args) => execFileSync(php(), ["artisan", ...args], { cwd: BACKEND, encoding: "utf8" })
const tinker = (code) => artisan("tinker", `--execute=${code}`).trim().split(/\s+/).pop()

function base32Decode(s) {
  const alphabet = "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567"
  let bits = ""
  for (const c of s.replace(/=+$/, "").toUpperCase()) bits += alphabet.indexOf(c).toString(2).padStart(5, "0")
  const bytes = []
  for (let i = 0; i + 8 <= bits.length; i += 8) bytes.push(parseInt(bits.slice(i, i + 8), 2))
  return Buffer.from(bytes)
}
function totp(secret, at = Date.now()) {
  const counter = Buffer.alloc(8)
  counter.writeBigUInt64BE(BigInt(Math.floor(at / 1000 / 30)))
  const h = createHmac("sha1", base32Decode(secret)).update(counter).digest()
  const o = h[h.length - 1] & 0xf
  return String((h.readUInt32BE(o) & 0x7fffffff) % 1_000_000).padStart(6, "0")
}
async function freshCode(secret) {
  while (30 - ((Date.now() / 1000) % 30) < 5) await new Promise((r) => setTimeout(r, 1000))
  return totp(secret)
}

async function step(name, fn) {
  try {
    await fn()
    log(name)
  } catch (e) {
    failures.push(`${name}: ${String(e?.message ?? e).split("\n")[0]}`)
    log(`FAILED ${name}`)
  }
}



async function signIn(page) {
  await page.goto(`${ADMIN}/login`)
  await page.getByLabel("Email address").fill(EMAIL)
  await page.getByRole("textbox", { name: "Password" }).fill(PASSWORD)
  await page.getByRole("button", { name: /sign in/i }).click()
  await page.waitForURL((u) => !u.pathname.endsWith("/login"), { timeout: 30000 })
  if (page.url().includes("set-up")) {
    await page.getByRole("button", { name: "Set up" }).click()
    const modal = page.locator(".fi-modal-open[role=dialog]").last()
    await modal.getByText("Or enter this code manually").waitFor()
    const secret = (await modal.locator("code, .font-mono, [class*='mono']").first().innerText()).replace(/\s+/g, "")
    process.env.__MFA = secret
    const code = await freshCode(secret)
    await modal.locator("input:visible:not([type=password]):not([type=hidden]):not([type=checkbox])").first().click()
    await page.keyboard.type(code, { delay: 40 })
    await modal.getByRole("textbox", { name: /current password/i }).fill(PASSWORD)
    await modal.getByRole("button", { name: /next/i }).click()
    const finish = page.getByRole("button", { name: /enable authenticator app/i })
    await finish.waitFor()
    await finish.click()
    await finish.waitFor({ state: "detached", timeout: 20000 }).catch(() => {})
    log("MFA set up for the dev administrator (secret masked, not stored)")
  } else if (await page.getByText(/6-digit code/i).count()) {
    if (!process.env.__MFA) throw new Error("MFA challenge shown: reset the dev administrator's MFA before running this script")
    await page.locator("input:visible").first().fill(await freshCode(process.env.__MFA))
    await page.getByRole("button", { name: /sign in|verify|confirm/i }).first().click()
    await page.waitForURL((u) => !u.pathname.includes("login"), { timeout: 30000 })
  }
}

function helpers(page) {
  const mask = [page.locator("img[src^='data:image/svg+xml'][alt*='QR'], .fi-modal-open code")]
  const ready = async () => {
    await page.waitForLoadState("networkidle")
    await page.locator(".fi-sidebar-item-label, .fi-topbar").first().waitFor({ state: "visible", timeout: 30000 })
    // Lazy widgets and relation managers render once scrolled into view.
    await page.evaluate(async () => {
      for (let y = 0; y < document.body.scrollHeight; y += 500) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 80)) }
      window.scrollTo(0, 0)
    })
    await page.waitForLoadState("networkidle")
    await page.waitForTimeout(1000)
  }
  const shot = (url, name, setup, fullPage = true) => step(name, async () => {
    if (url) await page.goto(url)
    await ready()
    if (setup) await setup()
    await page.waitForTimeout(700)
    await page.screenshot({ path: file(name), fullPage, mask })
  })
  const relation = (url, title, name) => step(name, async () => {
    await page.goto(url)
    await ready()
    await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight))
    await page.waitForTimeout(1500)
    const tab = page.getByRole("tab", { name: title, exact: true }).first()
    if (await tab.count()) { await tab.scrollIntoViewIfNeeded(); await tab.click(); await page.waitForTimeout(1200) }
    const table = page.locator(".fi-ta").filter({ hasText: title }).last()
    await table.locator(".fi-ta-row, .fi-ta-empty-state").first().waitFor({ state: "visible", timeout: 30000 })
    await table.scrollIntoViewIfNeeded()
    await page.waitForTimeout(600)
    await table.screenshot({ path: file(name), mask })
  })
  const openRecord = async (list, text) => {
    await page.goto(`${ADMIN}/${list}`)
    await ready()
    await page.getByRole("row").filter({ hasText: text }).first().getByRole("link").first().click()
    await page.waitForURL((u) => /\/\d+(\/edit)?$/.test(u.pathname), { timeout: 30000 })
    await ready()
    return page.url()
  }
  const modal = (url, button, name, opts = {}) => step(name, async () => {
    await page.goto(url)
    await ready()
    if (opts.group) await page.getByRole("button", { name: opts.group, exact: true }).first().click()
    await page.getByRole(opts.group ? "menuitem" : "button", { name: button, exact: true }).first().click()
    const m = page.locator(".fi-modal-open .fi-modal-window").last()
    await m.waitFor({ state: "visible", timeout: 20000 })
    await page.waitForTimeout(900)
    await page.screenshot({ path: file(name), mask })
    await page.keyboard.press("Escape")
    await page.waitForTimeout(400)
  })
  return { shot, relation, openRecord, modal, ready, mask }
}

const SITE = process.env.SITE_URL ?? "http://localhost:3200"

const fixtures = Number(tinker('echo DB::table("marketing_campaigns")->where("is_fixture", true)->count() + DB::table("articles")->where("is_fixture", true)->count();'))
if (fixtures > 0) throw new Error("Marketing fixtures already exist: run `php artisan marketing:fixtures --remove` first so the empty dashboard is genuine")

const browser = await chromium.launch()

// ---------- Administration (desktop) ----------
let issued = null
{
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } })
  const page = await ctx.newPage()
  await signIn(page)
  const { shot, openRecord, modal, ready, mask } = helpers(page)
  await page.goto(`${ADMIN}/marketing/campaigns`) // warm-up
  await ready()
  await shot(`${ADMIN}/marketing`, "admin/admin-01-marketing-dashboard-empty.png")

  log("creating labelled marketing fixtures…")
  artisan("marketing:fixtures")

  await shot(`${ADMIN}/marketing`, "admin/admin-02-marketing-dashboard-fixtures.png")
  await shot(`${ADMIN}/insights/articles`, "admin/admin-03-article-list.png")
  let article = null
  await step("open article", async () => { article = await openRecord("insights/articles", "Sample technical article") })
  if (article) await shot(article, "admin/admin-04-article-editor.png")
  let review = null
  await step("open article in review", async () => { review = await openRecord("insights/articles", "awaiting editorial review") })
  if (review) await shot(review, "admin/admin-05-editorial-review.png", null, false)
  await shot(`${ADMIN}/insights/approvals`, "admin/admin-05a-content-approvals.png")
  await shot(`${ADMIN}/insights/calendar`, "admin/admin-06-content-calendar.png")
  await shot(`${ADMIN}/insights/authors`, "admin/admin-07-author-management.png")
  await shot(`${ADMIN}/insights/topics`, "admin/admin-07a-topics.png")
  await shot(`${ADMIN}/marketing/campaigns`, "admin/admin-08-campaign-management.png")
  let lp = null
  await step("open landing page", async () => { lp = await openRecord("marketing/landing-pages", "Cloud cost review") })
  if (lp) await shot(lp, "admin/admin-09-landing-page-editor.png")
  await shot(`${ADMIN}/marketing/subscribers`, "admin/admin-10-subscriber-management.png")
  await shot(`${ADMIN}/marketing/segments`, "admin/admin-11-audience-segments.png")
  let ec = null
  await step("open email campaign", async () => { ec = await openRecord("marketing/email-campaigns", "Insights digest") })
  if (ec) {
    await shot(ec, "admin/admin-12-email-campaign-editor.png")
    await modal(ec, "Preview email", "admin/admin-13-email-preview.png")
  }
  await shot(`${ADMIN}/marketing/email-templates`, "admin/admin-13a-email-templates.png")
  await shot(`${ADMIN}/marketing/suppressions`, "admin/admin-14-suppression-management.png")
  await shot(`${ADMIN}/analytics/acquisition`, "admin/admin-15-analytics-acquisition.png")
  await shot(`${ADMIN}/analytics/conversions`, "admin/admin-15a-analytics-conversions.png")
  await shot(`${ADMIN}/analytics/campaigns`, "admin/admin-16-conversion-attribution.png")
  await shot(`${ADMIN}/analytics/content`, "admin/admin-16a-content-performance.png")
  await shot(`${ADMIN}/seo`, "admin/admin-17-seo-overview.png")
  await shot(`${ADMIN}/seo/metadata`, "admin/admin-18-metadata-list.png")
  await step("admin/admin-18a-metadata-editor.png", async () => {
    await page.goto(`${ADMIN}/seo/metadata`)
    await ready()
    await page.getByRole("button", { name: "Edit", exact: true }).first().click()
    await page.locator(".fi-modal-open .fi-modal-window").last().waitFor({ state: "visible", timeout: 20000 })
    await page.waitForTimeout(900)
    await page.screenshot({ path: file("admin/admin-18a-metadata-editor.png"), mask })
    await page.keyboard.press("Escape")
  })
  await shot(`${ADMIN}/seo/redirects`, "admin/admin-19-redirect-manager.png")
  await shot(`${ADMIN}/seo/sitemap`, "admin/admin-20-sitemap.png")
  await shot(`${ADMIN}/seo/social-images`, "admin/admin-21-social-images.png")
  await ctx.close()
}

// ---------- Public website ----------
async function publicShots(ctx, prefix, pages) {
  const page = await ctx.newPage()
  for (const [url, name, setup, fullPage = true] of pages) {
    await step(`${prefix}${name}`, async () => {
      const res = await page.goto(SITE + url)
      if (!res || res.status() >= 400) throw new Error(`${url} answered ${res?.status()}`)
      await page.waitForLoadState("networkidle")
      if (setup) await setup(page)
      await page.waitForTimeout(600)
      await page.screenshot({ path: file(`${prefix}${name}`), fullPage })
    })
  }
  await page.close()
}

// A real double opt-in for a fixture address, through the API (development mailer: nothing is sent).
function issueTokens() {
  const code = [
    'config(["mail.default" => "array"]);',
    '$n = app(App\\Modules\\Marketing\\Newsletter::class);',
    '$n->subscribe(["email" => "dev-fixture-screenshot@example.test", "first_name" => "Fixture", "topics" => ["cloud-and-devops"], "consent" => true], "newsletter_page");',
    '$s = App\\Modules\\Marketing\\Models\\NewsletterSubscriber::where("email", "dev-fixture-screenshot@example.test")->first();',
    '$t = Illuminate\\Support\\Str::random(48); $s->forceFill(["is_fixture" => true, "confirm_token_hash" => hash("sha256", $t), "confirm_expires_at" => now()->addDay()])->save();',
    'echo $t;',
  ].join(" ")
  return tinker(code)
}

{
  const consented = { cookies: [{ name: "wz_consent", value: encodeURIComponent(JSON.stringify({ v: "2026-12-31", analytics: false, marketing: false, at: "2026-12-31T00:00:00.000Z" })), domain: "localhost", path: "/", expires: -1, httpOnly: false, secure: false, sameSite: "Lax" }], origins: [] }
  const desk = await browser.newContext({ viewport: { width: 1440, height: 900 }, storageState: consented })
  await publicShots(desk, "public/", [
    ["/insights", "public-01-insights-landing.png"],
    ["/insights/dev-fixture-sample-technical-article", "public-02-featured-technical-article.png"],
    ["/insights/dev-fixture-sample-technical-article", "public-03-table-of-contents.png", async (p) => { await p.getByRole("navigation", { name: "On this page" }).scrollIntoViewIfNeeded() }, false],
    ["/insights/dev-fixture-sample-practical-guide", "public-04-related-articles.png", async (p) => { await p.getByRole("heading", { name: "Related articles" }).scrollIntoViewIfNeeded() }, false],
    ["/insights/topics/cloud-and-devops", "public-05-topic-page.png"],
    ["/", "public-06-homepage-insights.png", async (p) => { await p.getByRole("heading", { name: "Latest insights" }).scrollIntoViewIfNeeded() }, false],
    ["/campaigns/dev-fixture-cloud-cost-review", "public-07-campaign-landing.png"],
    ["/newsletter", "public-08-newsletter-subscription.png"],
  ])
  // Subscription flow with a real token.
  await step("issue fixture tokens", async () => { issued = issueTokens() })
  if (issued) {
    const page = await desk.newPage()
    await step("public/public-09-subscription-confirmation.png", async () => {
      await page.goto(`${SITE}/newsletter/confirm?token=${issued}`)
      await page.getByRole("button", { name: "Confirm my subscription" }).click()
      await page.getByRole("heading", { name: /subscribed/i }).waitFor({ timeout: 20000 })
      await page.screenshot({ path: file("public/public-09-subscription-confirmation.png"), fullPage: true, mask: [page.locator("a[href*='token=']")] })
      const href = await page.getByRole("link", { name: "Choose your topics" }).getAttribute("href")
      await page.goto(SITE + href)
      await page.getByRole("button", { name: "Save my topics" }).waitFor()
      await page.screenshot({ path: file("public/public-10-preference-management.png"), fullPage: true, mask: [page.locator("a[href*='token=']")] })
      await page.getByRole("link", { name: "Unsubscribe instead" }).click()
      await page.getByRole("button", { name: "Unsubscribe" }).click()
      await page.getByRole("heading", { name: /unsubscribed/i }).waitFor({ timeout: 20000 })
      await page.screenshot({ path: file("public/public-11-unsubscribe-confirmation.png"), fullPage: true })
    })
    await page.close()
  }
  await desk.close()
  const fresh = await browser.newContext({ viewport: { width: 1440, height: 900 } })
  await publicShots(fresh, "public/", [
    ["/about", "public-12-cookie-banner.png", null, false],
    ["/about", "public-13-cookie-preferences.png", async (p) => { await p.getByRole("button", { name: "Choose cookies" }).click() }, false],
  ])
  await fresh.close()

  // ---------- Mobile ----------
  const mob = await browser.newContext({ ...(await import("@playwright/test")).devices["Pixel 7"], storageState: consented })
  await publicShots(mob, "mobile/", [
    ["/insights", "mobile-01-insights-landing.png"],
    ["/insights/dev-fixture-sample-technical-article", "mobile-02-article-detail.png"],
    ["/insights/dev-fixture-sample-technical-article", "mobile-03-code-example.png", async (p) => { await p.locator("pre").first().scrollIntoViewIfNeeded() }, false],
    ["/campaigns/dev-fixture-cloud-cost-review", "mobile-04-campaign-landing.png"],
    ["/newsletter", "mobile-05-newsletter-form.png"],
  ])
  await mob.close()
  const mobFresh = await browser.newContext({ ...(await import("@playwright/test")).devices["Pixel 7"] })
  await publicShots(mobFresh, "mobile/", [
    ["/about", "mobile-06-consent-controls.png", async (p) => { await p.getByRole("button", { name: "Choose cookies" }).click() }, false],
  ])
  await mobFresh.close()
}

await browser.close()
if (failures.length) {
  console.log(`\n${failures.length} capture step(s) failed:`)
  for (const f of failures) console.log(" -", f)
  process.exitCode = 1
} else {
  console.log("\nAll Sprint 6 screenshots captured.")
}
