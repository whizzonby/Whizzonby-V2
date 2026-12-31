import "server-only"

import { cacheLife, cacheTag } from "next/cache"

import { ApiError, apiGet, apiGetInternal, apiGetWithMeta } from "@/lib/api/client"
import type {
  CaseStudyDetail, CaseStudySummary, IndustryDetail, IndustrySummary, Pagination, PreviewPayload, ProductDetail,
  ProductSummary, ProjectDetail, ProjectFacets, ProjectFilters, ProjectSummary,
} from "@/types/portfolio"

/*
 * Portfolio, products and industries (Sprint 3). Same rules as lib/site-data.ts: cached with the
 * "site-content" tag (revalidated by the API on change) and fail closed: if the API is
 * unavailable, nothing is shown and detail pages 404.
 */

const SLUG = /^[a-z0-9]+(?:-[a-z0-9]+)*$/
const ALLOWED_FILTERS = ["service", "industry", "classification", "technology", "status", "q", "page"] as const

/** Keeps only known, well-formed filter values (the API validates again). */
export function cleanFilters(input: Record<string, string | string[] | undefined>): ProjectFilters {
  const out: ProjectFilters = {}
  for (const key of ALLOWED_FILTERS) {
    const raw = input[key]
    const value = (Array.isArray(raw) ? raw[0] : raw)?.trim()
    if (!value) continue
    if (key === "q") out.q = value.slice(0, 100)
    else if (key === "page") {
      const n = Number(value)
      if (Number.isInteger(n) && n > 1 && n <= 1000) out.page = n
    } else if (SLUG.test(value.replaceAll("_", "-")) && value.length <= 80) out[key] = value
  }
  return out
}

function query(filters: ProjectFilters & { featured?: boolean; per_page?: number }): string {
  const params = new URLSearchParams()
  for (const [k, v] of Object.entries(filters)) {
    if (v === undefined || v === "" || v === false) continue
    params.set(k, v === true ? "1" : String(v))
  }
  const s = params.toString()
  return s ? `?${s}` : ""
}

const EMPTY_FACETS: ProjectFacets = { service: [], industry: [], classification: [], technology: [], status: [] }

export async function getProjects(filters: ProjectFilters = {}, perPage = 12): Promise<{ projects: ProjectSummary[]; pagination: Pagination; facets: ProjectFacets }> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  try {
    const res = await apiGetWithMeta<ProjectSummary[], { pagination: Pagination; facets: ProjectFacets }>(`/projects${query({ ...filters, per_page: perPage })}`)
    return { projects: res.data, pagination: res.meta.pagination, facets: res.meta.facets ?? EMPTY_FACETS }
  } catch (e) {
    // Invalid filters (422) simply match nothing. Any other failure is rethrown so an outage is never
    // cached as "no projects" (the listing would then 404).
    if (e instanceof ApiError && e.status === 422) return { projects: [], pagination: { total: 0, page: 1, per_page: perPage, last_page: 1 }, facets: EMPTY_FACETS }
    console.warn("[portfolio] projects unavailable:", (e as Error).message)
    throw e
  }
}

export async function getFeaturedProjects(limit = 3): Promise<ProjectSummary[]> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  try {
    return await apiGet<ProjectSummary[]>(`/projects${query({ featured: true, per_page: limit })}`)
  } catch {
    return []
  }
}

/**
 * One record, or null only when the API says it does not exist (404). Any other failure (timeout,
 * 5xx, network) is rethrown: returning null would make the page call notFound() and that 404
 * would be stored in the "use cache" entry, hiding published content (Sprint 5 §3.2).
 */
async function one<T>(path: `/${string}`, label: string): Promise<T | null> {
  try {
    return await apiGet<T>(path)
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) return null
    console.warn(`[portfolio] ${label} unavailable:`, (e as Error).message)
    throw e
  }
}

export async function getProject(slug: string): Promise<ProjectDetail | null> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  return SLUG.test(slug) ? one<ProjectDetail>(`/projects/${slug}`, "project") : null
}

export async function getCaseStudies(filters: Pick<ProjectFilters, "service" | "industry"> = {}): Promise<CaseStudySummary[]> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  try {
    return await apiGet<CaseStudySummary[]>(`/case-studies${query({ ...filters, per_page: 48 })}`)
  } catch {
    return []
  }
}

export async function getCaseStudy(slug: string): Promise<CaseStudyDetail | null> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  return SLUG.test(slug) ? one<CaseStudyDetail>(`/case-studies/${slug}`, "case study") : null
}

export async function getProducts(): Promise<ProductSummary[]> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  try {
    return await apiGet<ProductSummary[]>("/products")
  } catch {
    return []
  }
}

export async function getProduct(slug: string): Promise<ProductDetail | null> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  return SLUG.test(slug) ? one<ProductDetail>(`/products/${slug}`, "product") : null
}

export async function getIndustries(): Promise<IndustrySummary[]> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  try {
    return await apiGet<IndustrySummary[]>("/industries")
  } catch {
    return []
  }
}

export async function getIndustry(slug: string): Promise<IndustryDetail | null> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  return SLUG.test(slug) ? one<IndustryDetail>(`/industries/${slug}`, "industry") : null
}

/**
 * Draft preview for an administrator's expiring token. Never cached (no "use cache"), requested
 * with the internal token, and only ever rendered on noindex, no-store pages.
 */
export async function getPreview(token: string): Promise<{ payload: PreviewPayload; expiresAt: string | null } | null> {
  if (!/^[A-Za-z0-9]{64}$/.test(token)) return null
  try {
    const res = await apiGetInternal<PreviewPayload, { expires_at?: string }>(`/preview/${token}`)
    return { payload: res.data, expiresAt: res.meta.expires_at ?? null }
  } catch {
    return null
  }
}
