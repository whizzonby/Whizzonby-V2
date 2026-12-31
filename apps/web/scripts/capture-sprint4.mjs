/**
 * Sprint 4 screenshot capture (development only). Writes to docs/screenshots/sprint-4/.
 *
 *   DEV_ADMIN_PASSWORD=... WEB_URL=http://localhost:3000 node scripts/capture-sprint4.mjs
 *
 * Content shown:
 * - Public procurement pages show "[DEV FIXTURE]" records (php artisan procurement:fixtures). They are
 *   labelled development fixtures: no real company facts, registrations, insurance or documents.
 * - Secure access: a request is submitted and approved through the real service for a fixture
 *   document, exactly as the admin "Approve" action does.
 * - Admin: signs in as the [DEV] Super Administrator; MFA secrets and QR codes are masked.
 *   Reset that account's MFA first if it is already set up.
 * Workflow modals are opened and then cancelled, so no record changes.
 * Each shot is independent: a failure is logged and the run continues.
 */
import { chromium } from "@playwright/test"
import { execFileSync } from "node:child_process"
import { createHmac } from "node:crypto"
import { existsSync, mkdirSync } from "node:fs"
import path from "node:path"
import { fileURLToPath } from "node:url"

const WEB = process.env.WEB_URL ?? "http://localhost:3000"
const ADMIN = process.env.ADMIN_URL ?? "http://127.0.0.1:8000/admin"
const EMAIL = "super-administrator@example.test"
const PASSWORD = process.env.DEV_ADMIN_PASSWORD
if (!PASSWORD) throw new Error("Set DEV_ADMIN_PASSWORD to the development seed password")

const OUT = new URL("../../../docs/screenshots/sprint-4/", import.meta.url)
for (const sub of ["", "public/", "mobile/", "admin/"]) mkdirSync(fileURLToPath(new URL(sub, OUT)), { recursive: true })
const file = (name) => fileURLToPath(new URL(name, OUT))
const log = (...a) => console.log("[capture]", ...a)
const failures = []
const BACKEND = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../../backend")

function php() {
  const herd = path.join(process.env.USERPROFILE ?? "", ".config/herd/bin/php83/php.exe")
  return process.env.PHP_BIN ?? (existsSync(herd) ? herd : "php")
}
function tinker(code) {
  const out = execFileSync(php(), ["artisan", "tinker", `--execute=${code}`], { cwd: BACKEND, encoding: "utf8" })
  return out.trim().split(/\s+/).pop()
}
/** Submits and approves a request through the real service; returns the raw token (shown once). */
function accessToken(slug) {
  return tinker([
    `$s = app(App\\Modules\\Procurement\\DocumentRequestService::class);`,
    `$a = App\\Modules\\Identity\\Models\\User::role("super-administrator")->orderBy("id")->firstOrFail(); auth()->setUser($a);`,
    `$r = $s->submit(App\\Modules\\Procurement\\Models\\ProcurementDocument::where("slug","${slug}")->firstOrFail(), ["full_name" => "[DEV FIXTURE] Screenshot Requester",`,
    `"email" => "screenshot-${Date.now()}@example.test", "organisation" => "[DEV FIXTURE] Example Council", "purpose" => "[DEV FIXTURE] Supplier due diligence for screenshots."], "capture")["request"];`,
    `echo $s->approve($r, $a, "Screenshot", 14, 5);`,
  ].join(" "))
}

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

async function settle(page) {
  await page.waitForLoadState("networkidle")
  await page.evaluate(async () => {
    for (let y = 0; y < document.body.scrollHeight; y += 600) {
      window.scrollTo(0, y)
      await new Promise((r) => setTimeout(r, 60))
    }
    window.scrollTo(0, 0)
  })
  await page.waitForLoadState("networkidle")
  await page.waitForTimeout(1200)
}

/** Runs one capture step; a failure is recorded and the run continues. */
async function step(name, fn) {
  try {
    await fn()
    log(name)
  } catch (e) {
    failures.push(`${name}: ${String(e?.message ?? e).split("\n")[0]}`)
    log(`FAILED ${name}`)
  }
}
const shoot = (page, url, name, opts = {}) => step(name, async () => {
  await page.goto(url)
  await settle(page)
  await page.screenshot({ path: file(name), fullPage: opts.fullPage ?? true })
})

const browser = await chromium.launch()
const token = accessToken("fixture-data-protection-policy")
const verifyToken = accessToken("fixture-business-continuity-plan")

const fillRequest = async (page) => {
  await page.getByLabel("Full name").fill("[DEV FIXTURE] Screenshot Requester")
  await page.getByLabel("Work email address").fill(`screenshot-form-${Date.now()}@example.test`)
  await page.getByLabel("Organisation").fill("[DEV FIXTURE] Example Council")
  await page.getByLabel("Procurement reference").fill("FX-REQ-SHOT")
  await page.getByLabel("Why do you need this document?").fill("[DEV FIXTURE] Supplier due diligence for a technology procurement.")
  await page.getByLabel("I understand how my information will be used.").check()
}

// ---------- Desktop public pages ----------
if (!process.env.ADMIN_ONLY) {
  const page = await browser.newPage({ viewport: { width: 1440, height: 900 } })
  await shoot(page, `${WEB}/`, "public/desktop-01-home-updated.png")
  await shoot(page, `${WEB}/procurement`, "public/desktop-02-procurement-landing.png")
  await shoot(page, `${WEB}/procurement/supplier-profile`, "public/desktop-03-supplier-profile.png")
  await shoot(page, `${WEB}/procurement/capabilities`, "public/desktop-04-capabilities.png")
  await shoot(page, `${WEB}/procurement/documents`, "public/desktop-05-document-library.png")
  await shoot(page, `${WEB}/procurement/compliance`, "public/desktop-06-compliance.png")
  await shoot(page, `${WEB}/procurement/tender-collaboration`, "public/desktop-07-tender-collaboration.png")
  await shoot(page, `${WEB}/procurement/enquiry`, "public/desktop-08-procurement-enquiry.png")
  await shoot(page, `${WEB}/procurement/document-request?document=fixture-data-protection-policy`, "public/desktop-09-document-request.png")
  await step("public/desktop-10-request-confirmation.png", async () => {
    await page.goto(`${WEB}/procurement/document-request?document=fixture-data-protection-policy`)
    await settle(page)
    await fillRequest(page)
    await page.waitForTimeout(3500) // the form rejects submissions faster than a person could type
    await page.getByRole("button", { name: "Request document" }).click()
    await page.getByRole("status").waitFor({ timeout: 20000 })
    await page.waitForTimeout(500)
    await page.screenshot({ path: file("public/desktop-10-request-confirmation.png") })
  })
  await shoot(page, `${WEB}/procurement/access/${token}`, "public/desktop-11-secure-download.png")
  await shoot(page, `${WEB}/procurement/access/${verifyToken}`, "public/desktop-12-secure-download-email-verification.png")
  await step("public/desktop-13-invalid-access-link.png", async () => {
    const res = await page.goto(`${WEB}/procurement/access/${"A".repeat(64)}`)
    if (res?.status() !== 404) throw new Error(`expected 404, got ${res?.status()}`)
    await settle(page)
    await page.screenshot({ path: file("public/desktop-13-invalid-access-link.png") })
  })
  await step("public/desktop-14-procurement-menu.png", async () => {
    await page.goto(`${WEB}/`)
    await settle(page)
    await page.getByRole("navigation", { name: "Main" }).getByRole("button", { name: "Procurement" }).click()
    await page.waitForTimeout(600)
    await page.screenshot({ path: file("public/desktop-14-procurement-menu.png") })
  })
  await step("public/desktop-15-industry-procurement-link.png", async () => {
    await page.goto(`${WEB}/industries/government-public-sector`)
    await settle(page)
    const block = page.locator("section", { has: page.getByRole("heading", { name: "Buying through a procurement process?" }) }).first()
    await block.scrollIntoViewIfNeeded()
    await block.screenshot({ path: file("public/desktop-15-industry-procurement-link.png") })
  })
  await page.close()
}

// ---------- Mobile ----------
if (!process.env.ADMIN_ONLY) {
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true })
  const page = await ctx.newPage()
  await shoot(page, `${WEB}/procurement`, "mobile/mobile-01-procurement-landing.png")
  await shoot(page, `${WEB}/procurement/supplier-profile`, "mobile/mobile-02-supplier-profile.png")
  await shoot(page, `${WEB}/procurement/documents`, "mobile/mobile-03-document-directory.png")
  await shoot(page, `${WEB}/procurement/enquiry`, "mobile/mobile-04-procurement-enquiry.png")
  await shoot(page, `${WEB}/procurement/document-request?document=fixture-data-protection-policy`, "mobile/mobile-05-document-request.png")
  await step("mobile/mobile-06-procurement-navigation.png", async () => {
    await page.goto(`${WEB}/`)
    await settle(page)
    await page.getByRole("button", { name: /menu/i }).first().click()
    const dialog = page.getByRole("dialog")
    await dialog.getByRole("button", { name: "Procurement" }).click()
    await page.waitForTimeout(600)
    await page.screenshot({ path: file("mobile/mobile-06-procurement-navigation.png") })
  })
  await ctx.close()
}

// ---------- Administration ----------
{
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } })
  const page = await ctx.newPage()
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
    throw new Error("MFA challenge shown: reset the dev administrator's MFA before running this script")
  }

  const mask = [page.locator("img[src^='data:image/svg+xml'][alt*='QR'], .fi-modal-open code")]
  const ready = async () => {
    await page.waitForLoadState("networkidle")
    await page.locator(".fi-sidebar-item-label").first().waitFor({ state: "visible", timeout: 30000 })
    await page.waitForTimeout(800)
  }
  const adminShot = (url, name, setup, fullPage = true) => step(name, async () => {
    if (url) await page.goto(url)
    await ready()
    if (setup) await setup()
    await page.waitForTimeout(700)
    await page.screenshot({ path: file(name), fullPage, mask })
  })
  const relationShot = (url, tab, contentText, name) => step(name, async () => {
    await page.goto(url)
    await ready()
    // Relation managers are lazy Livewire components: they render only once scrolled into view.
    await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight))
    await page.waitForTimeout(1500)
    const button = page.getByRole("tab", { name: tab, exact: true }).first()
    if (await button.count()) {
      await button.scrollIntoViewIfNeeded()
      await button.click()
      await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight))
    }
    // The table for this relation is the one whose header carries its title.
    const table = page.locator(".fi-ta").filter({ hasText: tab }).last()
    const rows = table.locator(".fi-ta-row")
    await (contentText ? rows.filter({ hasText: contentText }) : rows).first().waitFor({ state: "visible", timeout: 30000 })
    await page.waitForTimeout(800)
    await table.scrollIntoViewIfNeeded()
    await table.screenshot({ path: file(name), mask })
  })
  /** Opens the first record in a list whose row contains the text and returns its edit/view URL. */
  const recordUrl = async (list, text) => {
    await page.goto(`${ADMIN}/${list}`)
    await ready()
    await page.getByRole("row").filter({ hasText: text }).first().getByRole("link").first().click()
    await page.waitForURL((u) => /\/\d+(\/edit)?$/.test(u.pathname), { timeout: 30000 })
    await ready()
    return page.url()
  }

  // The first page after sign-in renders with a collapsed sidebar, so warm up on another page first.
  await page.goto(`${ADMIN}/procurement/opportunities`)
  await ready()
  // Full-page capture collapses this page's sidebar, so use a tall viewport instead.
  await page.setViewportSize({ width: 1440, height: 1900 })
  await adminShot(`${ADMIN}/procurement`, "admin/admin-01-procurement-dashboard.png", null, false)
  await page.setViewportSize({ width: 1440, height: 900 })
  await adminShot(`${ADMIN}/procurement/opportunities`, "admin/admin-02-opportunity-list.png")
  let opp = null
  await step("open opportunity", async () => { opp = await recordUrl("procurement/opportunities", "Case management system replacement") })
  if (opp) {
    await adminShot(opp, "admin/admin-03-opportunity-editor.png", null, false)
    await relationShot(opp, "Qualification checklist", "[DEV FIXTURE]", "admin/admin-04-qualification-checklist.png")
    await relationShot(opp, "Tender requirements", "Method statement", "admin/admin-05-tender-requirements.png")
    await relationShot(opp, "Deadlines & reminders", "Internal bid review", "admin/admin-06-opportunity-deadlines.png")
    await relationShot(opp, "Status history", "Fixture progression", "admin/admin-07-opportunity-status-history.png")
  }
  await adminShot(`${ADMIN}/procurement/deadlines`, "admin/admin-08-deadline-management.png")
  await adminShot(`${ADMIN}/procurement/documents`, "admin/admin-09-document-library.png")
  let doc = null
  await step("open document", async () => { doc = await recordUrl("procurement/documents", "Business continuity summary") })
  if (doc) {
    await relationShot(doc, "Versions", null, "admin/admin-10-document-version-history.png")
    await adminShot(doc, "admin/admin-11-document-approval-history.png", async () => {
      await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight))
      const row = page.locator(".fi-ta").filter({ hasText: "Versions" }).last().locator(".fi-ta-row").first()
      await row.waitFor({ state: "visible", timeout: 30000 })
      await row.scrollIntoViewIfNeeded()
      const direct = row.getByRole("button", { name: "Approval history" })
      if (await direct.count()) await direct.first().click()
      else {
        // Row actions may sit in an action group.
        await row.locator("button:not([role=menuitem])").last().click()
        await page.getByRole("menuitem", { name: "Approval history" }).first().click()
      }
      await page.locator(".fi-modal-open").last().getByText(/SHA-256/).waitFor({ timeout: 30000 })
    }, false)
    await page.keyboard.press("Escape")
  }
  await adminShot(`${ADMIN}/procurement/document-requests`, "admin/admin-12-document-requests.png")
  let req = null
  await step("open request", async () => {
    const id = tinker('echo App\\Modules\\Procurement\\Models\\DocumentRequest::where("procurement_reference","FX-REQ-1")->value("id");')
    req = `${ADMIN}/procurement/document-requests/${id}`
  })
  if (req) {
    await adminShot(req, "admin/admin-13a-document-request-review.png", null, false)
    await relationShot(req, "Access grants", null, "admin/admin-13-access-grants.png")
  }
  await adminShot(`${ADMIN}/procurement/enquiries`, "admin/admin-14-procurement-enquiries.png")
  await adminShot(`${ADMIN}/procurement/supplier-registrations`, "admin/admin-15-supplier-registrations.png")
  await adminShot(`${ADMIN}/procurement/credentials`, "admin/admin-16-certifications.png")
  await adminShot(`${ADMIN}/procurement/insurance`, "admin/admin-17-insurance.png")
  await adminShot(`${ADMIN}/procurement/readiness`, "admin/admin-18-readiness-dashboard.png")
  await adminShot(`${ADMIN}/procurement/compliance`, "admin/admin-19-compliance-statements.png")
  await adminShot(`${ADMIN}/procurement/capability-statements`, "admin/admin-20-capability-statements.png")
  let cs = null
  await step("open statement", async () => { cs = await recordUrl("procurement/capability-statements", "Corporate Capability Statement") })
  if (cs) {
    await adminShot(cs, "admin/admin-21-capability-statement-editor.png", null, false)
    await relationShot(cs, "Version history", null, "admin/admin-22-capability-statement-versions.png")
  }
  await ctx.close()
}

await browser.close()
if (failures.length) {
  console.log(`[capture] ${failures.length} step(s) failed:\n - ${failures.join("\n - ")}`)
  process.exitCode = 1
}
log("done")
