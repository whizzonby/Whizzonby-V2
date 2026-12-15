import type { MetadataRoute } from "next"

import { env } from "@/lib/env"
import { liveRoutes } from "@/lib/routes"
import { getSitemapEntries } from "@/lib/site-data"

/**
 * XML sitemap. Coded routes marked "live" in lib/routes.ts, plus services and CMS pages the API
 * reports as published. Unpublished content is never included. Empty unless this is an
 * explicitly indexable production build.
 */
export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  if (!env.indexable) return []

  // "content" routes (portfolio, industries) come from the API only while they have published content.
  const coded = liveRoutes().filter((r) => !r.path.startsWith("/services/"))
  const published = await getSitemapEntries()
  const seen = new Set<string>()

  return [
    ...coded.map((r) => ({ path: r.path, updated_at: null as string | null })),
    ...published,
  ]
    .filter((e) => (seen.has(e.path) ? false : (seen.add(e.path), true)))
    .map((e) => ({
      url: new URL(e.path, env.siteUrl).toString(),
      lastModified: e.updated_at ? new Date(e.updated_at) : undefined,
      changeFrequency: "monthly" as const,
    }))
}
