/**
 * Sprint 3 screenshot capture (development only). Writes to docs/screenshots/sprint-3/.
 *
 *   DEV_ADMIN_PASSWORD=... WEB_URL=http://localhost:3100 node scripts/capture-sprint3.mjs
 *
 * Content shown:
 * - Public portfolio pages show "[DEV FIXTURE]" records (php artisan portfolio:fixtures --publish).
 *   They are labelled development fixtures, not real project evidence.
 * - Previews show the private draft CANDIDATES with labelled placeholder images
 *   (php artisan portfolio:fixtures --images). The drafts stay unpublished.
 * - Admin: signs in as the [DEV] Super Administrator; MFA secrets and QR codes are masked.
 *   Reset that account's MFA first if it is already set up.
 * Nothing here changes real candidate records: workflow modals are opened, then cancelled.
 */
import { chromium } from "@playwright/test"
import { execFileSync } from "node:child_process"
import { createHmac } from "node:crypto"
import { existsSync, mkdirSync, writeFileSync } from "node:fs"
import path from "node:path"
import { fileURLToPath } from "node:url"

const WEB = process.env.WEB_URL ?? "http://localhost:3000"
const ADMIN = process.env.ADMIN_URL ?? "http://127.0.0.1:8000/admin"
const EMAIL = "super-administrator@example.test"
const PASSWORD = process.env.DEV_ADMIN_PASSWORD
if (!PASSWORD) throw new Error("Set DEV_ADMIN_PASSWORD to the development seed password")

const OUT = new URL("../../../docs/screenshots/sprint-3/", import.meta.url)
mkdirSync(fileURLToPath(OUT), { recursive: true })
mkdirSync(fileURLToPath(new URL("testing/", OUT)), { recursive: true })
const file = (name) => fileURLToPath(new URL(name, OUT))
const log = (...a) => console.log("[capture]", ...a)
const BACKEND = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "../../backend")

function php() {
  const herd = path.join(process.env.USERPROFILE ?? "", ".config/herd/bin/php83/php.exe")
  return process.env.PHP_BIN ?? (existsSync(herd) ? herd : "php")
}
/** Issues a preview token exactly as the admin "Preview" action does. */
function previewToken(slug) {
  const target = slug ? `App\\Modules\\Portfolio\\Models\\Project::where("slug","${slug}")->firstOrFail()` : "null"
  const code = `echo App\\Modules\\Portfolio\\Models\\PreviewToken::issue(App\\Modules\\Identity\\Models\\User::role("super-administrator")->firstOrFail(), ${target});`
  const out = execFileSync(php(), ["artisan", "tinker", `--execute=${code}`], { cwd: BACKEND, encoding: "utf8" })
  return out.trim().split(/\s+/).pop()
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
  let code = totp(secret)
  while (30 - ((Date.now() / 1000) % 30) < 5) {
    await new Promise((r) => setTimeout(r, 1000))
    code = totp(secret)
  }
  return code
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
  // Let the sticky header settle after scrolling back to the top.
  await page.waitForTimeout(1200)
}

async function shoot(page, url, name, opts = {}) {
  await page.goto(url)
  await settle(page)
  await page.screenshot({ path: file(name), fullPage: opts.fullPage ?? true })
  log(name)
}

/** Screenshot of one section, located by its heading. */
async function shootSection(page, heading, name) {
  const section = page.locator("section", { has: page.getByRole("heading", { name: heading }) }).first()
  await section.scrollIntoViewIfNeeded()
  await page.waitForTimeout(300)
  await section.screenshot({ path: file(name) })
  log(name)
}

const browser = await chromium.launch()
const vpsPreview = previewToken("zero-to-production-vps-kit")
const layoutPreview = previewToken(null)

// ---------- Desktop public pages ----------
if (!process.env.ADMIN_ONLY) {
  const page = await browser.newPage({ viewport: { width: 1440, height: 900 } })
  await shoot(page, `${WEB}/`, "desktop-01-home-updated.png")
  await shoot(page, `${WEB}/our-work`, "desktop-02-our-work.png")
  await page.goto(`${WEB}/our-work?service=mobile-app-development`)
  await settle(page)
  await shootSection(page, "All projects", "desktop-03-portfolio-filtering.png")
  await shoot(page, `${WEB}/case-studies`, "desktop-04-case-studies.png")
  await shoot(page, `${WEB}/case-studies/dev-fixture-case-study`, "desktop-05-case-study.png")
  // Diagram presentation: only real, approved diagrams are ever published, so this is shown on a
  // private draft preview with a labelled fixture diagram.
  await page.goto(`${WEB}/preview/${vpsPreview}`)
  await settle(page)
  await shootSection(page, "Architecture", "desktop-06-architecture-diagram-preview.png")
  await shoot(page, `${WEB}/products`, "desktop-07-products.png")
  await shoot(page, `${WEB}/products/dev-fixture-product`, "desktop-08-product.png")
  for (const [p, name] of [
    ["/industries", "desktop-09-industries.png"],
    ["/industries/government-public-sector", "desktop-10-industry-government.png"],
    ["/industries/international-development", "desktop-11-industry-international-development.png"],
    ["/industries/financial-services", "desktop-12-industry-financial-services.png"],
    ["/industries/transport-logistics", "desktop-13-industry-transport-logistics.png"],
  ]) await shoot(page, `${WEB}${p}`, name)
  await page.goto(`${WEB}/contact?project=dev-fixture-mobile&service=mobile-app-development`)
  await settle(page)
  await page.screenshot({ path: file("desktop-14-contextual-enquiry.png") })
  log("desktop-14-contextual-enquiry.png")
  await shoot(page, `${WEB}/preview/${layoutPreview}`, "desktop-15-private-preview-portfolio-layout.png")

  // Accessibility tree snapshots: a supplementary check of what assistive technology is given
  // (not a substitute for manual screen-reader testing).
  for (const [p, name] of [["/case-studies/dev-fixture-case-study", "case-study"], ["/our-work", "our-work"], ["/industries/financial-services", "industry"]]) {
    await page.goto(`${WEB}${p}`, { waitUntil: "load" })
    writeFileSync(file(`testing/aria-snapshot-${name}.yaml`), await page.locator("main").ariaSnapshot())
    log(`testing/aria-snapshot-${name}.yaml`)
  }
  await page.close()
}

// ---------- Mobile ----------
if (!process.env.ADMIN_ONLY) {
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true })
  const page = await ctx.newPage()
  await shoot(page, `${WEB}/our-work`, "mobile-01-portfolio.png")
  await shoot(page, `${WEB}/case-studies/dev-fixture-case-study`, "mobile-02-case-study.png")
  await shoot(page, `${WEB}/products/dev-fixture-product`, "mobile-03-product.png")
  await shoot(page, `${WEB}/industries/education`, "mobile-04-industry.png")

  await page.goto(`${WEB}/preview/${vpsPreview}`)
  await settle(page)
  await page.getByRole("button", { name: /enlarge image 1 of/i }).click()
  await page.getByRole("dialog").waitFor()
  await page.waitForTimeout(500)
  await page.screenshot({ path: file("mobile-05-image-gallery.png") })
  log("mobile-05-image-gallery.png")
  await page.keyboard.press("Escape")

  await page.goto(`${WEB}/our-work?service=mobile-app-development`)
  await settle(page)
  const form = page.getByRole("search", { name: /filter and search projects/i })
  await form.scrollIntoViewIfNeeded()
  await page.waitForTimeout(300)
  await page.screenshot({ path: file("mobile-06-filtering.png") })
  log("mobile-06-filtering.png")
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
  await page.waitForURL((u) => !u.pathname.endsWith("/login"), { timeout: 20000 })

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
  /** php artisan serve is single-threaded: wait until Alpine has rendered the sidebar labels. */
  const ready = async () => {
    await page.waitForLoadState("networkidle")
    await page.locator(".fi-sidebar-item-label").first().waitFor({ state: "visible", timeout: 30000 })
    await page.waitForTimeout(800)
  }
  const adminShot = async (url, name, setup, fullPage = true) => {
    if (url) await page.goto(url)
    await ready()
    if (setup) await setup()
    await page.waitForTimeout(700)
    await page.screenshot({ path: file(name), fullPage, mask })
    log(name)
  }
  /** Opens a lazily loaded relation-manager tab below the form and captures just that panel. */
  const relationShot = async (tab, contentText, name) => {
    await ready()
    const button = page.getByRole("tab", { name: tab }).or(page.getByRole("button", { name: tab })).first()
    await button.scrollIntoViewIfNeeded()
    await button.click()
    // Relation managers load lazily (inactive tabs keep a "Loading..." placeholder), so wait for
    // content that only exists once this panel has rendered: a table cell or a header button.
    await page.locator("td, button").filter({ hasText: contentText }).first().waitFor({ state: "visible", timeout: 30000 })
    await page.waitForTimeout(800)
    const panel = page.locator(".fi-resource-relation-managers, .fi-sc-tabs").last()
    await panel.scrollIntoViewIfNeeded()
    await panel.screenshot({ path: file(name), mask })
    log(name)
  }
  const openRecord = async (list, name, pattern) => {
    await page.goto(`${ADMIN}/${list}`)
    await ready()
    await page.getByRole("link", { name }).first().click()
    await page.waitForURL(pattern)
    await ready()
  }

  await adminShot(`${ADMIN}/projects`, "admin-01-projects-list.png")
  await openRecord("projects", "Zero-to-Production VPS Deployment Kit", /\/projects\/\d+\/edit/)
  const vpsEdit = page.url()
  await adminShot(null, "admin-02-project-editor.png", null, false)
  await adminShot(null, "admin-03-project-verification-record.png", async () => {
    await page.getByRole("tab", { name: /Verification record/ }).click()
    await page.getByText("Internal only").first().waitFor()
  }, false)
  await page.goto(vpsEdit)
  await relationShot("Evidence (private)", "Add evidence", "admin-04-project-evidence.png")
  await page.goto(vpsEdit)
  await relationShot("Images, screenshots and diagrams", "Attach image", "admin-05-media-gallery-management.png")
  // Approval workflow: open "Submit for review" on a real draft, capture, then cancel (no change).
  await adminShot(vpsEdit, "admin-06-approval-workflow-submit.png", async () => {
    await page.getByRole("button", { name: "Submit for review" }).click()
    await page.getByText("The record will be locked for review").waitFor({ timeout: 30000 })
  }, false)
  await page.keyboard.press("Escape")
  // A published fixture shows the full workflow history.
  await openRecord("projects", "[DEV FIXTURE] Platform project", /\/projects\/\d+\/edit/)
  await adminShot(null, "admin-07-project-workflow-published.png", null, false)
  await relationShot("Publication history", "Claims approved", "admin-08-publication-history.png")
  await openRecord("case-studies", "[DEV FIXTURE] Case study for layout testing", /\/case-studies\/\d+\/edit/)
  await adminShot(null, "admin-09-case-study-editor.png", null, false)
  await openRecord("products", "[DEV FIXTURE] Product", /\/products\/\d+\/edit/)
  await adminShot(null, "admin-10-product-editor.png", null, false)
  await openRecord("industries", "Financial Services", /\/industries\/\d+\/edit/)
  await adminShot(null, "admin-11-industry-editor.png", null, false)
  await adminShot(`${ADMIN}/technologies`, "admin-12-technologies.png")
  await ctx.close()
}

await browser.close()
log("done")
