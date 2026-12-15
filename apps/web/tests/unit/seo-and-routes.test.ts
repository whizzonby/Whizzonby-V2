import { describe, expect, it } from "vitest"

import { flattenRoutes, liveRoutes, SITE_ROUTES } from "@/lib/routes"
import { jsonLdScript, organizationJsonLd } from "@/lib/seo"
import { EMPTY_SETTINGS } from "@/lib/site-data"

describe("information architecture", () => {
  it("documents every route from the specification", () => {
    const paths = flattenRoutes().map((r) => r.path)
    for (const p of ["/", "/about", "/services/cloud-devops", "/industries/transport-logistics", "/procurement", "/accessibility"]) {
      expect(paths).toContain(p)
    }
    expect(paths).toHaveLength(30)
  })

  it("publishes only completed Sprint 2 routes; future sections stay planned", () => {
    const live = liveRoutes().map((r) => r.path)
    expect(live).toContain("/")
    expect(live).toContain("/our-approach")
    for (const future of ["/industries", "/our-work", "/procurement", "/insights", "/case-studies"]) {
      expect(SITE_ROUTES.find((r) => r.path === future)?.status).toBe("planned")
    }
  })
})

describe("structured data", () => {
  it("is not emitted until the legal name is verified and published", () => {
    expect(organizationJsonLd(EMPTY_SETTINGS)).toBeNull()
  })

  it("includes only the facts that have been published", () => {
    const ld = organizationJsonLd({ ...EMPTY_SETTINGS, legal: { legal_name: "Example Ltd" } })
    expect(ld).toMatchObject({ "@type": "Organization", legalName: "Example Ltd" })
    expect(ld).not.toHaveProperty("telephone")
    expect(ld).not.toHaveProperty("address")
    expect(ld).not.toHaveProperty("aggregateRating")
  })

  it("escapes < so JSON-LD can't break out of its script tag", () => {
    expect(jsonLdScript({ name: "</script><script>alert(1)</script>" })).not.toContain("</script>")
  })
})
