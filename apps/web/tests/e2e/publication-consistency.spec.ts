import { expect, test } from "@playwright/test"
import { execFileSync } from "node:child_process"
import { existsSync } from "node:fs"
import path from "node:path"

/*
 * Sprint 5 §3.2: publication and withdrawal are visible on the very next request.
 *
 * Runs in its own Playwright project after the desktop and mobile projects, because it unpublishes
 * a shared portfolio fixture. Meaningful only against a production build with revalidation wired:
 *   pnpm build && REVALIDATE_SECRET=<s> pnpm start --port 3200
 *   E2E_PORT=3200 FRONTEND_INTERNAL_URL=http://localhost:3200 FRONTEND_REVALIDATE_SECRET=<s> pnpm test:e2e
 * (Under `next dev` nothing is cached, so it passes trivially.) Without revalidation it fails:
 * stale content is served after withdrawal.
 */
test.describe("publication consistency (Sprint 5 §3.2)", () => {
  /** Runs a publication workflow step through the backend, as the admin action does. */
  function workflow(step: "unpublish" | "publish", slug: string) {
    const herd = path.join(process.env.USERPROFILE ?? "", ".config/herd/bin/php83/php.exe")
    const php = process.env.PHP_BIN ?? (existsSync(herd) ? herd : "php")
    const code = `app(App\\Modules\\Portfolio\\PublicationWorkflow::class)->${step}(App\\Modules\\Portfolio\\Models\\Project::where("slug","${slug}")->firstOrFail(), App\\Modules\\Identity\\Models\\User::role("super-administrator")->orderBy("id")->firstOrFail(), "E2E consistency check"); echo "ok";`
    const out = execFileSync(php, ["artisan", "tinker", `--execute=${code}`], { cwd: path.resolve(__dirname, "../../../backend"), encoding: "utf8" })
    expect(out).toContain("ok")
  }

  test("withdrawal and republication are visible on the very next request, with no waiting or retries", async ({ request }) => {
        const url = "/our-work/dev-fixture-research"
    expect((await request.get(url)).status()).toBe(200) // warm the cache first
    workflow("unpublish", "dev-fixture-research")
    try {
      // The very next response must already be the not-found page. With Cache Components the first
      // request after an expiry streams the shell, so its status can be 200; it then carries the
      // not-found UI and noindex, and the following request is a real 404 (Next.js 16 docs,
      // loading.js "Status codes"). The project itself must never be served again.
      const first = await request.get(url)
      const body = await first.text()
      expect([200, 404]).toContain(first.status())
      expect(body).not.toContain("[DEV FIXTURE] Research project")
      expect(body).toContain('name="robots" content="noindex"')
      expect(body).toContain("Page not found")
      expect((await request.get(url)).status()).toBe(404)
      expect(await (await request.get("/our-work")).text()).not.toContain("[DEV FIXTURE] Research project")
    } finally {
      workflow("publish", "dev-fixture-research")
    }
    const back = await request.get(url)
    expect(back.status()).toBe(200)
    expect(await back.text()).toContain("[DEV FIXTURE] Research project")
  })
})
