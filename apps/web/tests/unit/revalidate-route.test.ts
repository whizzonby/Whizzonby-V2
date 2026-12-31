// @vitest-environment node
import { beforeEach, describe, expect, it, vi } from "vitest"

/*
 * Sprint 5 §3.2: publication and withdrawal must be visible on the next request. The webhook
 * expires tags immediately; "max" would serve the stale page (e.g. withdrawn content) once more.
 */
const revalidateTag = vi.fn()
vi.mock("next/cache", () => ({ revalidateTag }))
vi.mock("@/lib/env", () => ({ env: { revalidateSecret: "s3cret" } }))

const { POST } = await import("@/app/api/revalidate/route")

const call = (body: unknown, secret = "s3cret") =>
  POST(new Request("http://localhost/api/revalidate", {
    method: "POST",
    headers: { "content-type": "application/json", "x-revalidate-secret": secret },
    body: JSON.stringify(body),
  }))

describe("revalidation webhook", () => {
  beforeEach(() => revalidateTag.mockClear())

  it("expires known tags immediately, so the next request never gets stale content", async () => {
    const res = await call({ tags: ["site-content", "procurement"] })
    expect(res.status).toBe(200)
    expect(revalidateTag).toHaveBeenCalledWith("site-content", { expire: 0 })
    expect(revalidateTag).toHaveBeenCalledWith("procurement", { expire: 0 })
    expect(revalidateTag).not.toHaveBeenCalledWith(expect.anything(), "max")
  })

  it("rejects a wrong secret and ignores unknown tags", async () => {
    expect((await call({ tags: ["site-content"] }, "wrong")).status).toBe(403)
    expect((await call({ tags: ["anything-else"] })).status).toBe(422)
    expect(revalidateTag).not.toHaveBeenCalled()
  })
})
