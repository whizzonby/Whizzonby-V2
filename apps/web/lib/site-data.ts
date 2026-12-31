import "server-only"

import { cacheLife, cacheTag } from "next/cache"

import { ApiError, apiGet } from "@/lib/api/client"
import type { PageDetail, PublicNavigation, PublicSettings, ServiceDetail, ServiceSummary, SitemapEntry } from "@/types/api"

export const EMPTY_SETTINGS: PublicSettings = { branding: {}, company: {}, contact: {}, legal: {}, social: [] }
export const EMPTY_NAVIGATION: PublicNavigation = { header: [], footer: [] }

/*
 * Cached website data. Every loader:
 *  - uses 'use cache' with a short lifetime plus a tag, which the API revalidates on change
 *    (see app/api/revalidate/route.ts)
 *  - fails closed: if the API is unavailable, nothing is published (empty settings and
 *    navigation, missing pages 404) rather than showing stale or placeholder content
 */

export async function getSiteSettings(): Promise<PublicSettings> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-settings")
  try {
    return { ...EMPTY_SETTINGS, ...(await apiGet<PublicSettings>("/site/settings")) }
  } catch (e) {
    console.warn("[site-data] settings unavailable, rendering without published settings:", (e as Error).message)
    return EMPTY_SETTINGS
  }
}

export async function getNavigation(): Promise<PublicNavigation> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-navigation")
  try {
    return { ...EMPTY_NAVIGATION, ...(await apiGet<PublicNavigation>("/site/navigation")) }
  } catch (e) {
    console.warn("[site-data] navigation unavailable, rendering without navigation:", (e as Error).message)
    return EMPTY_NAVIGATION
  }
}

export async function getServices(): Promise<ServiceSummary[]> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  try {
    return await apiGet<ServiceSummary[]>("/services")
  } catch (e) {
    console.warn("[site-data] services unavailable:", (e as Error).message)
    return []
  }
}

/** Returns null when the service doesn't exist or isn't published (the page then 404s). */
export async function getService(slug: string): Promise<ServiceDetail | null> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  try {
    return await apiGet<ServiceDetail>(`/services/${encodeURIComponent(slug)}`)
  } catch (e) {
    // Only a real 404 means "no such service"; other failures are rethrown so they are never cached as 404.
    if (e instanceof ApiError && e.status === 404) return null
    console.warn("[site-data] service unavailable:", slug, (e as Error).message)
    throw e
  }
}

export async function getPage(slug: string): Promise<PageDetail | null> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  try {
    return await apiGet<PageDetail>(`/pages/${encodeURIComponent(slug)}`)
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) return null
    console.warn("[site-data] page unavailable:", slug, (e as Error).message)
    throw e
  }
}

export async function getSitemapEntries(): Promise<SitemapEntry[]> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  try {
    return await apiGet<SitemapEntry[]>("/site/sitemap")
  } catch {
    return []
  }
}

/** Verified, public security contact (for security.txt). Null when none is published. */
export async function getSecurityContact(): Promise<{ contact: string; verified_at: string | null } | null> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-settings")
  try {
    return await apiGet<{ contact: string; verified_at: string | null }>("/site/security-contact")
  } catch {
    return null
  }
}

/** Brand name for display. The trading name is a brand constant, not a verified legal fact. */
export function brandName(settings: PublicSettings): string {
  return settings.branding.brand_name ?? "Whizzonby"
}
