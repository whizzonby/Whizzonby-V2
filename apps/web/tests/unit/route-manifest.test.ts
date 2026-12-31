import { readdirSync } from "node:fs"
import path from "node:path"
import { afterEach, describe, expect, it, vi } from "vitest"

import { decide, invalidateRouteManifest, isContentPath, RESERVED_SEGMENTS } from "@/lib/route-manifest"

/* Sprint 6 §3.2 (ADR-046): real 404 and redirect statuses decided before rendering. */

const manifest = (paths: string[], redirects: { from: string; to: string; status: number }[] = []) =>
  new Response(JSON.stringify({ data: { version: 1, paths, redirects } }), { status: 200 })

afterEach(() => {
  vi.unstubAllGlobals()
  invalidateRouteManifest()
})

describe("route manifest decisions", () => {
  it("passes published paths, 404s unknown dynamic paths and redirects with the real status", async () => {
    vi.stubGlobal("fetch", vi.fn(async () => manifest(["/services/cloud-devops", "/insights/a-real-article"], [{ from: "/our-work/platform", to: "/case-studies/platform", status: 308 }])))
    expect(await decide("/services/cloud-devops")).toEqual({ kind: "pass" })
    expect(await decide("/services/cloud-devops/")).toEqual({ kind: "pass" })
    expect(await decide("/services/not-a-service")).toEqual({ kind: "not-found" })
    expect(await decide("/insights/a-real-article")).toEqual({ kind: "pass" })
    expect(await decide("/insights/withdrawn-article")).toEqual({ kind: "not-found" })
    expect(await decide("/our-work/platform")).toEqual({ kind: "redirect", to: "/case-studies/platform", status: 308 })
    expect(await decide("/privacy")).toEqual({ kind: "not-found" }) // an unpublished CMS page
    expect(await decide("/contact")).toEqual({ kind: "pass" }) // coded route, not content
  })

  it("never reports an API outage as missing content", async () => {
    vi.stubGlobal("fetch", vi.fn(async () => { throw new TypeError("fetch failed") }))
    expect(await decide("/services/cloud-devops")).toEqual({ kind: "pass" })
    vi.stubGlobal("fetch", vi.fn(async () => new Response("down", { status: 503 })))
    expect(await decide("/insights/anything")).toEqual({ kind: "pass" })
  })

  it("refetches once on a miss so a just-published page is not 404ed, and invalidation drops the cache", async () => {
    const fetchMock = vi.fn(async () => manifest([]))
    vi.stubGlobal("fetch", fetchMock)
    await decide("/services/cloud-devops") // first fetch
    fetchMock.mockImplementation(async () => manifest(["/services/new-service"]))
    invalidateRouteManifest()
    expect(await decide("/services/new-service")).toEqual({ kind: "pass" })
  })

  it("classifies content paths", () => {
    expect(isContentPath("/insights/topics/cloud")).toBe(true)
    expect(isContentPath("/insights/topics")).toBe(false)
    expect(isContentPath("/campaigns/public-sector")).toBe(true)
    expect(isContentPath("/newsletter/confirm")).toBe(false)
    expect(isContentPath("/legacy-page.html")).toBe(false)
  })

  it("reserves every coded top-level route in app/(site)", () => {
    const dir = path.resolve(__dirname, "../../app/(site)")
    const coded = readdirSync(dir, { withFileTypes: true }).filter((d) => d.isDirectory() && !d.name.startsWith("[") && !d.name.startsWith("("))
    for (const d of coded) expect(RESERVED_SEGMENTS.has(d.name), d.name).toBe(true)
  })
})

describe("invalidation during an in-flight fetch (Sprint 6 race fix)", () => {
  it("never caches or returns a manifest fetched before the invalidation", async () => {
    let release: (r: Response) => void = () => undefined
    const stale = new Promise<Response>((r) => { release = r })
    const fetchMock = vi.fn()
      .mockReturnValueOnce(stale) // started before publication
      .mockResolvedValueOnce(manifest(["/insights/new-article"])) // after publication
    vi.stubGlobal("fetch", fetchMock)

    const before = decide("/insights/new-article") // starts the first fetch
    invalidateRouteManifest() // the article is published and revalidation arrives
    const after = decide("/insights/new-article") // must not reuse the in-flight, pre-publication fetch
    release(manifest([]))

    expect((await after).kind).toBe("pass")
    await before
    // The stale result was discarded, so the cache holds the post-publication manifest.
    expect((await decide("/insights/new-article")).kind).toBe("pass")
  })
})

describe("listing pages that depend on live articles (Sprint 6)", () => {
  it("answers 404 for /insights and /newsletter when the manifest doesn't list them, and passes when it does", async () => {
    vi.stubGlobal("fetch", vi.fn().mockResolvedValue(manifest([])))
    expect((await decide("/insights")).kind).toBe("not-found")
    expect((await decide("/newsletter")).kind).toBe("not-found")
    invalidateRouteManifest()
    vi.stubGlobal("fetch", vi.fn().mockResolvedValue(manifest(["/insights", "/newsletter"])))
    expect((await decide("/insights")).kind).toBe("pass")
    expect((await decide("/newsletter")).kind).toBe("pass")
    // Newsletter token pages are utility pages, never decided by the manifest.
    expect(isContentPath("/newsletter/confirm")).toBe(false)
  })
})
