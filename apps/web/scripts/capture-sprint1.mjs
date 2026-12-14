/**
 * Sprint 1 verification and screenshot capture (development only).
 *
 * 1. Signs in to the admin panel as the [DEV] Super Administrator
 * 2. Is forced to set up MFA. Reads the TOTP secret from the setup modal, confirms with a real code
 * 3. Signs out, signs in again and passes the MFA challenge with a fresh code
 * 4. Captures the screenshots the Sprint 1 report requires into docs/screenshots/
 *
 * Usage: node scripts/capture-sprint1.mjs   (needs both dev servers running and the dev seed loaded)
 */
import { chromium } from "@playwright/test"
import { createHmac } from "node:crypto"
import { fileURLToPath } from "node:url"

const ADMIN = process.env.ADMIN_URL ?? "http://127.0.0.1:8000/admin"
const WEB = process.env.WEB_URL ?? "http://localhost:3000"
const OUT = new URL("../../../docs/screenshots/", import.meta.url)
const EMAIL = "super-administrator@example.test"
const PASSWORD = process.env.DEV_ADMIN_PASSWORD // the DEV_SEED_PASSWORD used when seeding; never committed
if (!PASSWORD) throw new Error("Set DEV_ADMIN_PASSWORD to the development seed password")

function base32Decode(s) {
  const alphabet = "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567"
  let bits = ""
  for (const c of s.replace(/=+$/, "").toUpperCase()) bits += alphabet.indexOf(c).toString(2).padStart(5, "0")
  const bytes = []
  for (let i = 0; i + 8 <= bits.length; i += 8) bytes.push(parseInt(bits.slice(i, i + 8), 2))
  return Buffer.from(bytes)
}

/** RFC 6238 TOTP: 30-second step, 6 digits, HMAC-SHA1. */
function totp(secret, at = Date.now()) {
  const counter = Buffer.alloc(8)
  counter.writeBigUInt64BE(BigInt(Math.floor(at / 1000 / 30)))
  const h = createHmac("sha1", base32Decode(secret)).update(counter).digest()
  const o = h[h.length - 1] & 0xf
  return String((h.readUInt32BE(o) & 0x7fffffff) % 1_000_000).padStart(6, "0")
}

/** Waits until a fresh 30-second window starts, so a code isn't reused or about to expire. */
async function freshCode(secret, last) {
  let code = totp(secret)
  while (code === last || 30 - ((Date.now() / 1000) % 30) < 5) {
    await new Promise((r) => setTimeout(r, 1000))
    code = totp(secret)
  }
  return code
}

async function typeOtp(page, scope, code) {
  // The one-time code field is the first visible, non-password input in the scope.
  const first = scope.locator("input:visible:not([type=password]):not([type=hidden]):not([type=checkbox])").first()
  await first.click()
  await page.keyboard.type(code, { delay: 40 })
}

const shot = (page, name, opts = {}) => page.screenshot({ path: fileURLToPath(new URL(name, OUT)), ...opts })

const browser = await chromium.launch()
const log = (...a) => console.log("[capture]", ...a)

// ---------- Public site ----------
{
  const desktop = await browser.newPage({ viewport: { width: 1440, height: 900 } })
  await desktop.goto(WEB)
  await desktop.waitForLoadState("networkidle")
  await shot(desktop, "01-public-desktop.png", { fullPage: true })

  await desktop.goto(`${WEB}/dev/components`)
  await desktop.waitForLoadState("networkidle")
  await shot(desktop, "06-component-showcase.png", { fullPage: true })
  await desktop.close()

  const mobile = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true })
  await mobile.goto(WEB)
  await mobile.waitForLoadState("networkidle")
  await shot(mobile, "02-public-mobile.png", { fullPage: true })
  await mobile.getByRole("button", { name: "Open menu" }).click()
  await mobile.getByRole("dialog").getByRole("button", { name: "[DEV] Design system" }).click()
  await mobile.waitForTimeout(400)
  await shot(mobile, "02b-public-mobile-menu.png")
  await mobile.close()
  log("public screenshots captured")
}

// ---------- Admin: login + forced MFA setup ----------
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } })
const page = await ctx.newPage()
const external = []
page.on("request", (r) => { if (!r.url().startsWith("http://127.0.0.1:8000") && !r.url().startsWith("data:")) external.push(r.url()) })

await page.goto(`${ADMIN}/login`)
await shot(page, "03-admin-login.png")
await page.getByLabel("Email address").fill(EMAIL)
await page.getByRole("textbox", { name: "Password" }).fill(PASSWORD)
await page.getByRole("button", { name: /sign in/i }).click()
await page.waitForURL(/multi-factor-authentication\/set-up/)
log("forced to MFA setup:", page.url())

await page.getByRole("button", { name: "Set up" }).click()
const modal = page.locator(".fi-modal-open[role=dialog]").last()
await modal.getByText("Or enter this code manually").waitFor()
await page.waitForTimeout(500)
await shot(page, "03b-admin-mfa-setup.png")
const secret = (await modal.locator("code, .font-mono, [class*='mono']").first().innerText()).replace(/\s+/g, "")
if (!/^[A-Z2-7]{16,}$/.test(secret)) throw new Error(`Unexpected secret format: ${secret}`)
log("TOTP secret read from setup modal (length)", secret.length)

let code = await freshCode(secret)
await typeOtp(page, modal, code)
await modal.getByRole("textbox", { name: /current password/i }).fill(PASSWORD)
await modal.getByRole("button", { name: /next|confirm|enable/i }).click()

// Recovery codes step. The code was accepted if we get here; enabling redirects into the panel.
const finish = page.getByRole("button", { name: /enable authenticator app/i })
await finish.waitFor()
log("TOTP code accepted, recovery codes shown")
await finish.click()
await finish.waitFor({ state: "detached", timeout: 20000 }).catch(() => {})
await page.waitForTimeout(1000)
await page.goto(ADMIN)
await page.waitForLoadState("networkidle")
if (page.url().includes("set-up")) throw new Error("MFA setup did not complete")
log("MFA enabled, reached:", page.url())

// ---------- Sign out, sign in again: MFA challenge ----------
await ctx.clearCookies()
await page.goto(`${ADMIN}/login`)
await page.getByLabel("Email address").fill(EMAIL)
await page.getByRole("textbox", { name: "Password" }).fill(PASSWORD)
await page.getByRole("button", { name: /sign in/i }).click()
await page.waitForTimeout(1500)
const challengeText = await page.locator("body").innerText()
if (!/code|authenticat/i.test(challengeText)) throw new Error("Expected an MFA challenge after password sign-in")
await shot(page, "03c-admin-mfa-challenge.png")
const code2 = await freshCode(secret, code)
await typeOtp(page, page, code2) // the field auto-submits on the 6th digit
await page.waitForURL((u) => !u.pathname.includes("login"), { timeout: 15000 })
await page.waitForLoadState("networkidle")
log("MFA challenge passed:", page.url())

await shot(page, "04-admin-dashboard.png", { fullPage: true })
await page.goto(`${ADMIN}/settings/company`)
await page.waitForLoadState("networkidle")
await shot(page, "05-admin-company-settings.png", { fullPage: true })
await page.goto(`${ADMIN}/roles`)
await page.waitForLoadState("networkidle")
await shot(page, "05b-admin-roles.png")
await page.goto(`${ADMIN}/audit-logs`)
await page.waitForLoadState("networkidle")
await shot(page, "05c-admin-audit-log.png")
await page.goto(`${ADMIN}/navigation`)
await page.waitForLoadState("networkidle")
await shot(page, "05d-admin-navigation.png")

log("external requests made by the admin panel:", external.length ? external : "none")
await browser.close()
