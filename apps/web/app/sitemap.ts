import type { MetadataRoute } from "next"

import { env } from "@/lib/env"
import { liveRoutes } from "@/lib/routes"

/**
 * XML sitemap. Only routes marked "live" in lib/routes.ts are included. In Sprint 1 no
 * route is live, so the sitemap is intentionally empty. CMS pages join the sitemap when page
 * rendering is built.
 */
export default function sitemap(): MetadataRoute.Sitemap {
  if (!env.indexable) return []

  return liveRoutes().map((r) => ({
    url: new URL(r.path, env.siteUrl).toString(),
    changeFrequency: "monthly",
  }))
}
