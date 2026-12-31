/**
 * Sprint 5 screenshot capture (development only). Writes to docs/screenshots/sprint-5/.
 *
 *   DEV_ADMIN_PASSWORD=... node scripts/capture-sprint5.mjs
 *
 * Steps:
 * 1. Captures the executive dashboard with no CRM or commercial records (fails if any exist).
 * 2. Runs `php artisan crm:fixtures` (labelled "[DEV FIXTURE]" records through the real workflows).
 * 3. Captures the admin screens listed in Sprint 5 §51, then representative mobile layouts.
 * Signs in as the [DEV] Super Administrator; MFA secrets and QR codes are masked. Reset that
 * account's MFA first if it is already set up. Modals are opened and then cancelled, so no record
 * changes. PDF previews are documented by the page images from `commercial:sample-pdfs` +
 * pdf-qa.py, because headless Chromium does not render PDFs. Remove the fixtures afterwards with
 * `php artisan crm:fixtures --remove`.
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

const OUT = new URL("../../../docs/screenshots/sprint-5/", import.meta.url)
for (const sub of ["", "admin/", "mobile/"]) mkdirSync(fileURLToPath(new URL(sub, OUT)), { recursive: true })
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

const crmCount = Number(tinker('echo DB::table("organisations")->count() + DB::table("commercial_opportunities")->count() + DB::table("proposals")->count();'))
if (crmCount > 0) throw new Error("CRM records already exist: run `php artisan crm:fixtures --remove` first so the empty dashboard is genuine")

const browser = await chromium.launch()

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

// ---------- Administration (desktop) ----------
{
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } })
  const page = await ctx.newPage()
  await signIn(page)
  const { shot, relation, openRecord, modal, ready, mask } = helpers(page)

  await page.goto(`${ADMIN}/business-development/organisations`) // warm-up: the first page after sign-in collapses the sidebar
  await ready()
  await page.setViewportSize({ width: 1440, height: 2000 })
  await shot(`${ADMIN}`, "admin/admin-01-dashboard-empty.png", null, false)

  log("creating labelled CRM fixtures…")
  artisan("crm:fixtures")

  await shot(`${ADMIN}`, "admin/admin-02-dashboard-fixtures.png", null, false)
  await page.setViewportSize({ width: 1440, height: 900 })
  await step("admin/admin-03-navigation.png", async () => {
    await page.goto(`${ADMIN}/business-development`)
    await ready()
    await page.setViewportSize({ width: 1440, height: 1700 })
    await page.waitForTimeout(600)
    await page.locator(".fi-sidebar").first().screenshot({ path: file("admin/admin-03-navigation.png") })
    await page.setViewportSize({ width: 1440, height: 900 })
  })
  await step("admin/admin-04-global-search.png", async () => {
    await page.goto(`${ADMIN}/business-development`)
    await ready()
    await page.locator(".fi-global-search-field input").fill("Example")
    await page.locator(".fi-global-search-results-ctn").waitFor({ state: "visible", timeout: 20000 })
    await page.waitForTimeout(1200)
    await page.screenshot({ path: file("admin/admin-04-global-search.png"), mask })
  })
  await step("admin/admin-05-notification-centre.png", async () => {
    await page.goto(`${ADMIN}/business-development`)
    await ready()
    await page.locator(".fi-topbar-database-notifications-btn").first().click()
    await page.locator(".fi-modal-open .fi-modal-window").last().waitFor({ state: "visible", timeout: 20000 })
    await page.waitForTimeout(1200)
    await page.screenshot({ path: file("admin/admin-05-notification-centre.png"), mask })
    await page.keyboard.press("Escape")
  })
  await shot(`${ADMIN}/my-notifications`, "admin/admin-05a-notification-preferences.png")

  // Business development
  await shot(`${ADMIN}/business-development`, "admin/admin-06-bd-overview.png")
  await shot(`${ADMIN}/business-development/organisations`, "admin/admin-07-organisation-list.png")
  let org = null
  await step("open organisation", async () => { org = await openRecord("business-development/organisations", "Hillcrest Example Council") })
  if (org) await shot(org, "admin/admin-08-organisation-detail.png")
  await shot(`${ADMIN}/business-development/contacts`, "admin/admin-09-contact-management.png")
  let enquiry = null
  await step("open enquiry", async () => {
    const id = tinker('echo App\\Modules\\Enquiries\\Models\\Enquiry::where("organisation","like","%Northfield Example Housing%")->value("id");')
    enquiry = `${ADMIN}/enquiries/${id}`
  })
  if (enquiry) await modal(enquiry, "Convert", "admin/admin-10-enquiry-conversion.png")
  await shot(`${ADMIN}/business-development/leads`, "admin/admin-11-lead-management.png")
  await shot(`${ADMIN}/business-development/opportunities`, "admin/admin-12-pipeline-table.png")
  await page.setViewportSize({ width: 1600, height: 1000 })
  await shot(`${ADMIN}/business-development/pipeline-board`, "admin/admin-13-pipeline-kanban.png", null, false)
  await page.setViewportSize({ width: 1440, height: 900 })
  let opp = null
  await step("open opportunity", async () => { opp = await openRecord("business-development/opportunities", "Cloud migration of case management") })
  if (opp) {
    await shot(opp, "admin/admin-14-opportunity-detail.png", null, false)
    await relation(opp, "Qualification checklist", "admin/admin-15-qualification-checklist.png")
    await relation(opp, "Activity timeline", "admin/admin-16-activity-timeline.png")
  }
  await shot(`${ADMIN}/business-development/tasks`, "admin/admin-17-task-management.png")
  await shot(`${ADMIN}/business-development/calendar`, "admin/admin-18-follow-up-calendar.png")

  // Commercial
  await shot(`${ADMIN}/commercial/proposals`, "admin/admin-19-proposal-list.png")
  let draft = null
  await step("open draft proposal", async () => { draft = await openRecord("commercial/proposals", "Cloud migration proposal") })
  if (draft) await shot(draft, "admin/admin-20-proposal-editor.png", null, false)
  let review = null
  await step("open proposal in review", async () => { review = await openRecord("commercial/proposals", "tender response") })
  if (review) await modal(review, "Approve", "admin/admin-21-proposal-approval.png")
  let accepted = null
  await step("open accepted proposal", async () => { accepted = await openRecord("commercial/proposals", "Volunteer management system proposal") })
  if (accepted) {
    await relation(accepted, "Version history", "admin/admin-22-proposal-version-history.png")
    await relation(accepted, "Approval history", "admin/admin-22a-proposal-approval-history.png")
  }
  let quote = null
  await step("open quotation", async () => { quote = await openRecord("commercial/quotations", "Volunteer management system build") })
  if (quote) await shot(quote, "admin/admin-23-quotation-editor.png")
  await shot(`${ADMIN}/commercial/contracts`, "admin/admin-24-contract-register.png")
  let contract = null
  await step("open contract", async () => { contract = await openRecord("commercial/contracts", "Volunteer management system agreement") })
  if (contract) await shot(contract, "admin/admin-25-contract-detail.png")
  await shot(`${ADMIN}/commercial/documents`, "admin/admin-26-commercial-documents.png")
  let doc = null
  await step("open commercial document", async () => { doc = await openRecord("commercial/documents", "Volunteer management system") })
  if (doc) await relation(doc, "Versions", "admin/admin-27-commercial-document-versions.png")
  await shot(`${ADMIN}/commercial/tax-rates`, "admin/admin-28-tax-rates.png")

  // Procurement and partnerships
  let tender = null
  await step("open tender", async () => { tender = await openRecord("procurement/opportunities", "Patient booking platform") })
  if (tender) {
    await shot(tender, "admin/admin-29-linked-procurement-opportunity.png", null, false)
    await relation(tender, "Qualification checklist", "admin/admin-30-procurement-qualification.png")
  }
  let partner = null
  await step("open partnership", async () => { partner = await openRecord("partnerships/partners", "Lakeside Example Systems") })
  if (partner) await shot(partner, "admin/admin-31-partner-organisation.png")
  await shot(`${ADMIN}/partnerships/collaboration-opportunities`, "admin/admin-32-partnership-opportunities.png")

  // Reports
  await shot(`${ADMIN}/reports/pipeline`, "admin/admin-33-report-pipeline-performance.png")
  await shot(`${ADMIN}/reports/lead-sources`, "admin/admin-34-report-lead-sources.png")
  await shot(`${ADMIN}/reports/proposals`, "admin/admin-35-report-proposal-performance.png")
  await shot(`${ADMIN}/reports/forecast`, "admin/admin-36-report-revenue-forecast.png")
  await shot(`${ADMIN}/approval-policies`, "admin/admin-37-approval-policies.png")

  // ---------- Mobile administration ----------
  const mctx = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, storageState: await ctx.storageState() })
  const m = await mctx.newPage()
  const mh = helpers(m)
  await mh.shot(`${ADMIN}`, "mobile/mobile-01-dashboard.png")
  await mh.shot(`${ADMIN}/business-development/opportunities`, "mobile/mobile-02-opportunity-list.png")
  await mh.shot(`${ADMIN}/business-development/pipeline-board`, "mobile/mobile-03-pipeline-board.png", null, false)
  if (opp) await mh.shot(opp, "mobile/mobile-04-opportunity-detail.png")
  await mh.shot(`${ADMIN}/business-development/tasks`, "mobile/mobile-05-tasks.png")
  await step("mobile/mobile-06-navigation.png", async () => {
    await m.goto(`${ADMIN}/business-development`)
    await mh.ready()
    await m.locator(".fi-topbar-open-sidebar-btn, button[aria-label*='sidebar' i]").first().click()
    await m.waitForTimeout(900)
    await m.screenshot({ path: file("mobile/mobile-06-navigation.png") })
  })
  await mctx.close()
  await ctx.close()
}

await browser.close()
if (failures.length) {
  console.log(`\n${failures.length} capture step(s) failed:`)
  for (const f of failures) console.log(" -", f)
  process.exitCode = 1
} else {
  console.log("\nAll Sprint 5 screenshots captured.")
}
