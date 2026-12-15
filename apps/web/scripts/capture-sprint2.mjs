/**
 * Sprint 2 screenshot capture (development only). Writes to docs/screenshots/sprint-2/.
 *
 *   DEV_ADMIN_PASSWORD=... node scripts/capture-sprint2.mjs
 *
 * - Scrolls each page before a full-page capture so lazy-loaded images render.
 * - Submits one real enquiry through the mobile contact form (development database only).
 * - Signs in as the [DEV] Super Administrator. If MFA isn't set up yet it is set up with a
 *   real TOTP code. QR codes and secrets are masked in every capture.
 */
import { chromium } from "@playwright/test"
import { createHmac } from "node:crypto"
import { mkdirSync } from "node:fs"
import { fileURLToPath } from "node:url"

const WEB = process.env.WEB_URL ?? "http://localhost:3000"
const ADMIN = process.env.ADMIN_URL ?? "http://127.0.0.1:8000/admin"
const EMAIL = "super-administrator@example.test"
const PASSWORD = process.env.DEV_ADMIN_PASSWORD
if (!PASSWORD) throw new Error("Set DEV_ADMIN_PASSWORD to the development seed password")

const OUT = new URL("../../../docs/screenshots/sprint-2/", import.meta.url)
mkdirSync(fileURLToPath(OUT), { recursive: true })
const file = (name) => fileURLToPath(new URL(name, OUT))
const log = (...a) => console.log("[capture]", ...a)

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
async function freshCode(secret, last) {
  let code = totp(secret)
  while (code === last || 30 - ((Date.now() / 1000) % 30) < 5) {
    await new Promise((r) => setTimeout(r, 1000))
    code = totp(secret)
  }
  return code
}

async function settle(page) {
  await page.waitForLoadState("networkidle")
  // Scroll through the page so lazy images load, then return to the top.
  await page.evaluate(async () => {
    for (let y = 0; y < document.body.scrollHeight; y += 600) {
      window.scrollTo(0, y)
      await new Promise((r) => setTimeout(r, 60))
    }
    window.scrollTo(0, 0)
  })
  await page.waitForLoadState("networkidle")
  await page.waitForTimeout(300)
}

async function shoot(page, url, name, opts = {}) {
  await page.goto(url)
  await settle(page)
  await page.screenshot({ path: file(name), fullPage: opts.fullPage ?? true, ...opts })
  log(name)
}

const browser = await chromium.launch()

// ---------- Desktop public pages ----------
{
  const page = await browser.newPage({ viewport: { width: 1440, height: 900 } })
  await shoot(page, `${WEB}/`, "desktop-01-home-full.png")
  await page.screenshot({ path: file("desktop-02-home-hero.png") })
  log("desktop-02-home-hero.png")

  // Mega menu (keyboard-opened, as a user would)
  const trigger = page.getByRole("navigation", { name: "Main" }).getByRole("button", { name: "Services" })
  await trigger.focus()
  await page.keyboard.press("Enter")
  await page.getByRole("link", { name: "Cloud Engineering & DevOps" }).first().waitFor()
  await page.waitForTimeout(400)
  await page.screenshot({ path: file("desktop-03-mega-menu.png"), clip: { x: 0, y: 0, width: 1440, height: 560 } })
  log("desktop-03-mega-menu.png")
  await page.keyboard.press("Escape")

  for (const [path, name] of [
    ["/about", "desktop-04-about.png"],
    ["/services", "desktop-05-services.png"],
    ["/services/software-engineering", "desktop-06-service-software-engineering.png"],
    ["/services/cloud-devops", "desktop-07-service-cloud-devops.png"],
    ["/services/cybersecurity", "desktop-08-service-cybersecurity.png"],
    ["/services/ai-data", "desktop-09-service-ai-data.png"],
    ["/our-approach", "desktop-10-our-approach.png"],
    ["/partnerships", "desktop-11-partnerships.png"],
    ["/contact", "desktop-12-contact.png"],
  ]) await shoot(page, `${WEB}${path}`, name)
  await page.close()
}

// ---------- Mobile public pages + a real enquiry ----------
{
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true })
  const page = await ctx.newPage()
  await shoot(page, `${WEB}/`, "mobile-01-home-full.png")

  await page.getByRole("button", { name: "Open menu" }).click()
  await page.getByRole("dialog").getByRole("button", { name: "Services" }).click()
  await page.waitForTimeout(400)
  await page.screenshot({ path: file("mobile-02-navigation.png") })
  log("mobile-02-navigation.png")
  await page.keyboard.press("Escape")

  await shoot(page, `${WEB}/services/cybersecurity`, "mobile-03-service-page.png")

  await page.goto(`${WEB}/contact?service=cloud-devops`)
  await settle(page)
  await page.getByLabel("Full name").fill("[DEV] Screenshot Example")
  await page.getByLabel(/Organisation/).fill("[DEV] Example Organisation")
  await page.getByLabel("Email address").fill("screenshot@example.test")
  await page.getByLabel("Country").selectOption("GB")
  await page.getByLabel(/Estimated budget/).selectOption("15k_50k")
  await page.getByLabel(/Tell us about your project/).fill("[Development sample] We would like to discuss moving two internal applications to AWS with automated deployments.")
  await page.getByLabel("I understand how my information will be used.").check()
  await page.getByRole("heading", { name: /Let's discuss/ }).scrollIntoViewIfNeeded()
  await page.screenshot({ path: file("mobile-04-contact-form.png"), fullPage: true })
  log("mobile-04-contact-form.png")
  await page.waitForTimeout(3500) // a realistic fill time (faster submissions are treated as spam)
  await page.getByRole("button", { name: "Send enquiry" }).click()
  await page.getByRole("heading", { name: /Thank you, your enquiry has been sent/ }).waitFor({ timeout: 20000 })
  const reference = await page.locator("strong").filter({ hasText: /^WZ-/ }).innerText()
  await page.screenshot({ path: file("mobile-05-enquiry-confirmation.png") })
  log("mobile-05-enquiry-confirmation.png", reference)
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
  const adminShot = async (url, name, setup) => {
    await page.goto(url)
    await page.waitForLoadState("networkidle")
    if (setup) await setup()
    await page.waitForTimeout(600)
    await page.screenshot({ path: file(name), fullPage: true, mask })
    log(name)
  }

  await adminShot(`${ADMIN}`, "admin-01-enquiries-dashboard.png")
  await adminShot(`${ADMIN}/enquiries`, "admin-02-enquiry-list.png")
  await page.goto(`${ADMIN}/enquiries`)
  await page.getByRole("link", { name: /WZ-/ }).first().waitFor().catch(() => {})
  const firstRow = page.locator("table tbody tr").first()
  await firstRow.click()
  await page.waitForURL(/\/enquiries\/\d+/)
  // The notes relation manager loads lazily: wait for it before capturing.
  await adminShot(page.url(), "admin-03-enquiry-detail.png", async () => { await page.mouse.wheel(0, 4000); await page.getByText("Internal notes").first().waitFor({ timeout: 20000 }); await page.mouse.wheel(0, -4000) })
  await adminShot(`${ADMIN}/services`, "admin-04-service-list.png")
  await page.goto(`${ADMIN}/services`)
  await page.getByRole("link", { name: "Cybersecurity" }).first().click()
  await page.waitForURL(/\/services\/\d+\/edit/)
  await adminShot(page.url(), "admin-05-service-edit.png")
  await adminShot(`${ADMIN}/pages`, "admin-06-page-list.png")
  await page.goto(`${ADMIN}/pages`)
  await page.getByRole("link", { name: "Privacy notice" }).first().click()
  await page.waitForURL(/\/pages\/\d+\/edit/)
  await adminShot(page.url(), "admin-07-page-edit-legal-draft.png")
  await adminShot(`${ADMIN}/media`, "admin-08-media-library.png")
  await adminShot(`${ADMIN}/settings/contact`, "admin-09-contact-settings.png")
  await ctx.close()
}

await browser.close()
log("done")
