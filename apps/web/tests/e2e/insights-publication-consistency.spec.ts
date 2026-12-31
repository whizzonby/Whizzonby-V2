import { expect, test } from "@playwright/test"
import { execFileSync } from "node:child_process"
import { existsSync } from "node:fs"
import path from "node:path"

/*
 * Sprint 6: an article goes live and is withdrawn through the real workflow, and the public site
 * follows on the very next request (route manifest + revalidation, ADR-046). Runs in the isolated
 * "publication-consistency" project, against a production build with revalidation wired (see
 * publication-consistency.spec.ts). Uses one temporary [TEST] article; the twelve editorial drafts
 * are never published.
 */

function fixture(step: "publish" | "withdraw" | "cleanup") {
  const herd = path.join(process.env.USERPROFILE ?? "", ".config/herd/bin/php83/php.exe")
  const php = process.env.PHP_BIN ?? (existsSync(herd) ? herd : "php")
  const script = path.resolve(__dirname, "support/insights-fixture.php").replaceAll("\\", "/")
  let out: string
  try {
    out = execFileSync(php, ["artisan", "tinker", `--execute=require '${script}';`], {
      cwd: path.resolve(__dirname, "../../../backend"), encoding: "utf8", env: { ...process.env, E2E_STEP: step }, stdio: ["ignore", "pipe", "pipe"],
    })
  } catch (e) {
    const err = e as { stdout?: string; stderr?: string }
    throw new Error(`fixture ${step} failed:
${err.stdout ?? ""}
${err.stderr ?? ""}`)
  }
  expect(out).toContain("ok")
}

const SLUG = "e2e-test-article"

test.describe("Insights publication (Sprint 6)", () => {
  // One shared fixture: the steps must run in order, in one worker, with one cleanup.
  test.describe.configure({ mode: "serial" })
  test.afterAll(() => fixture("cleanup"))

  test("an unpublished article is a real 404 before publication", async ({ request }) => {
    expect((await request.get(`/insights/${SLUG}`)).status()).toBe(404)
  })

  test("publication is visible immediately; withdrawal is a 404 on the very next request", async ({ request, page }) => {
    fixture("publish")

    const res = await request.get(`/insights/${SLUG}`)
    expect(res.status()).toBe(200)
    const html = await res.text()
    expect(html).toContain("[TEST] E2E published article")
    expect(html).toContain('"@type":"Article"') // ArticleType::schemaType(): Article, or BlogPosting for announcements
    expect(html).toContain("/api/og/article/e2e-test-article")

    // The listing, the newsletter page and the generated sharing image exist once something is live.
    expect(await (await request.get("/insights")).text()).toContain("[TEST] E2E published article")
    expect((await request.get("/newsletter")).status()).toBe(200)
    const og = await request.get(`/api/og/article/${SLUG}`)
    expect(og.status()).toBe(200)
    expect(og.headers()["content-type"]).toContain("image/png")
    // The image endpoint renders only published records, never arbitrary text.
    expect((await request.get("/api/og/article/not-a-real-article")).status()).toBe(404)

    // Rendered article: table of contents, code example, labelled table, references.
    await page.goto(`/insights/${SLUG}`)
    await expect(page.getByRole("navigation", { name: "On this page" })).toBeVisible()
    await expect(page.getByRole("region", { name: "Test table" })).toBeVisible()
    await expect(page.getByRole("heading", { name: "References" })).toBeVisible()

    fixture("withdraw")
    expect((await request.get(`/insights/${SLUG}`)).status()).toBe(404)
    expect(await (await request.get("/insights")).text()).not.toContain("[TEST] E2E published article")
  })
})
