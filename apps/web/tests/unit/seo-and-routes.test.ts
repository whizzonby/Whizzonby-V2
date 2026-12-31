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
    // Sprint 4 added the procurement centre: /procurement plus six content pages and the document-request utility route.
    expect(paths).toHaveLength(38) // Sprint 6 adds /newsletter
  })

  it("publishes completed routes; content routes depend on published content; future sections stay planned", () => {
    const all = flattenRoutes()
    const live = liveRoutes().map((r) => r.path)
    expect(live).toContain("/")
    expect(live).toContain("/our-approach")
    // Sprint 3 and 4: these exist only while the API has published content behind them.
    for (const content of [
      "/industries", "/our-work", "/case-studies", "/products",
      "/procurement", "/procurement/supplier-profile", "/procurement/documents", "/procurement/compliance",
    ]) {
      expect(all.find((r) => r.path === content)?.status).toBe("content")
      expect(live).not.toContain(content)
    }
    // Utility routes (form confirmations, secure access) never reach navigation or the sitemap.
    expect(all.find((r) => r.path === "/procurement/document-request")?.status).toBe("preview")
    expect(all.some((r) => r.path.startsWith("/procurement/access"))).toBe(false)
    // Sprint 6: Insights and the newsletter exist only while articles are live (content routes).
    expect(SITE_ROUTES.find((r) => r.path === "/insights")?.status).toBe("content")
    expect(SITE_ROUTES.find((r) => r.path === "/newsletter")?.status).toBe("content")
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
