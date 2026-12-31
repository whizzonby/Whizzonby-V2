import { afterEach, describe, expect, it, vi } from "vitest"

/*
 * Sprint 5 §3.2: only a real API 404 may become "not found". A timeout or server error must be
 * rethrown, otherwise the page calls notFound() and that 404 is stored in the "use cache" entry,
 * hiding published content until the cache expires.
 */
vi.mock("next/cache", () => ({ cacheLife: () => {}, cacheTag: () => {} }))
vi.mock("@/lib/env", () => ({ env: { apiInternalUrl: "http://api.test" } }))

const respond = (status: number, body: unknown) =>
  vi.stubGlobal("fetch", vi.fn(async () => new Response(JSON.stringify(body), { status, headers: { "content-type": "application/json" } })))

afterEach(() => vi.unstubAllGlobals())

describe("detail fetchers", () => {
  it("return null for a genuine 404", async () => {
    respond(404, { error: { code: "not_found", message: "Not found" } })
    const { getProject, getIndustry } = await import("@/lib/portfolio-data")
    const { getService, getPage } = await import("@/lib/site-data")
    await expect(getProject("missing")).resolves.toBeNull()
    await expect(getIndustry("missing")).resolves.toBeNull()
    await expect(getService("missing")).resolves.toBeNull()
    await expect(getPage("missing")).resolves.toBeNull()
  })

  it("rethrow server errors instead of reporting not found", async () => {
    respond(503, { error: { code: "unavailable", message: "Down" } })
    vi.spyOn(console, "warn").mockImplementation(() => {})
    const { getProject, getIndustry, getProjects } = await import("@/lib/portfolio-data")
    const { getService, getPage } = await import("@/lib/site-data")
    await expect(getProject("real-project")).rejects.toThrow()
    await expect(getIndustry("real-industry")).rejects.toThrow()
    await expect(getService("real-service")).rejects.toThrow()
    await expect(getPage("real-page")).rejects.toThrow()
    await expect(getProjects()).rejects.toThrow()
  })

  it("rethrow network failures", async () => {
    vi.stubGlobal("fetch", vi.fn(async () => { throw new TypeError("fetch failed") }))
    vi.spyOn(console, "warn").mockImplementation(() => {})
    const { getProject } = await import("@/lib/portfolio-data")
    await expect(getProject("real-project")).rejects.toThrow(/API unreachable/)
  })

  it("treat invalid project filters (422) as no matches", async () => {
    respond(422, { error: { code: "validation_failed", message: "Invalid" } })
    const { getProjects } = await import("@/lib/portfolio-data")
    await expect(getProjects({ service: "x" })).resolves.toMatchObject({ projects: [], pagination: { total: 0 } })
  })
})
