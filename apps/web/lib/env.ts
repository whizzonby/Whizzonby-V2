import "server-only"

/**
 * Server-side environment. These values never reach the browser bundle: nothing here
 * uses the NEXT_PUBLIC_ prefix and the module is marked server-only.
 *
 * SITE_ENV is read at build time and controls behaviour that must not leak into production:
 *   - development | staging: noindex everywhere, component showcase available
 *   - production: showcase removed (404), indexing only if SITE_INDEXABLE=true
 */
export type SiteEnv = "development" | "staging" | "production"

function siteEnv(): SiteEnv {
  const v = process.env.SITE_ENV
  return v === "production" || v === "staging" ? v : "development"
}

export const env = {
  siteEnv: siteEnv(),
  /** Public origin of this website, used for canonical URLs, the sitemap and Open Graph tags. */
  siteUrl: (process.env.SITE_URL ?? "http://localhost:3000").replace(/\/+$/, ""),
  /** Laravel API base URL as seen from the Next.js server (a container hostname in Docker). */
  apiInternalUrl: (process.env.API_INTERNAL_URL ?? "http://localhost:8000").replace(/\/+$/, ""),
  /** Shared secret proving to the API that forwarded visitor IPs come from this server. */
  internalApiToken: process.env.INTERNAL_API_TOKEN ?? "",
  /** Secret the API presents when asking this server to revalidate cached content. */
  revalidateSecret: process.env.REVALIDATE_SECRET ?? "",
  /** Must be explicitly true, and SITE_ENV must be production, before search engines are allowed to index. */
  indexable: siteEnv() === "production" && process.env.SITE_INDEXABLE === "true",
} as const

export const isShowcaseEnabled = () => env.siteEnv !== "production"
