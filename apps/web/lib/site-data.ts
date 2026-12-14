import "server-only"

import { cacheLife, cacheTag } from "next/cache"

import { apiGet } from "@/lib/api/client"
import type { PublicNavigation, PublicSettings } from "@/types/api"

export const EMPTY_SETTINGS: PublicSettings = { branding: {}, company: {}, contact: {}, legal: {}, social: [] }
export const EMPTY_NAVIGATION: PublicNavigation = { header: [], footer: [] }

/**
 * Published company settings. If the API is unavailable the site renders with nothing
 * published, rather than failing or showing stale placeholders. That matches the rule that
 * unverified information stays unpublished.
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

/** Brand name for display. The trading name is a brand constant, not a verified legal fact. */
export function brandName(settings: PublicSettings): string {
  return settings.branding.brand_name ?? "Whizzonby"
}
