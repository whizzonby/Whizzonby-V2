import type { MetadataRoute } from "next"

import { env } from "@/lib/env"

/**
 * Development and staging block every crawler. Production allows crawling only when
 * SITE_INDEXABLE=true, and never of /dev.
 */
export default function robots(): MetadataRoute.Robots {
  if (!env.indexable) {
    return { rules: [{ userAgent: "*", disallow: "/" }] }
  }

  return {
    rules: [{ userAgent: "*", allow: "/", disallow: ["/dev/", "/api/", "/preview/", "/procurement/access/", "/procurement/document-request"] }],
    sitemap: `${env.siteUrl}/sitemap.xml`,
  }
}
