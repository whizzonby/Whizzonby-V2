import "server-only"

import { cacheLife, cacheTag } from "next/cache"

import { ApiError, apiGet, apiGetWithMeta } from "@/lib/api/client"
import type { ArticleDetail, ArticleSummary, AuthorDetail, LandingPage, TopicDetail, TopicRef, TopicSummary } from "@/types/insights"
import type { Pagination } from "@/types/portfolio"

/*
 * Insights and campaign pages (Sprint 6). Same rules as lib/portfolio-data.ts: cached with the
 * "site-content" tag (revalidated by the API on publish, withdraw or edit) and detail lookups
 * return null only on a real 404, so an API outage is never cached as "not found".
 */

const SLUG = /^[a-z0-9]+(?:-[a-z0-9]+)*$/

async function one<T>(path: `/${string}`, label: string): Promise<T | null> {
  try {
    return await apiGet<T>(path)
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) return null
    console.warn(`[insights] ${label} unavailable:`, (e as Error).message)
    throw e
  }
}

export async function getArticles(page = 1, perPage = 12): Promise<{ items: ArticleSummary[]; pagination: Pagination; topics: TopicSummary[] }> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  const safePage = Number.isInteger(page) && page >= 1 && page <= 500 ? page : 1
  try {
    const res = await apiGetWithMeta<ArticleSummary[], { pagination: Pagination; topics: TopicSummary[] }>(`/insights?page=${safePage}&per_page=${perPage}`)
    return { items: res.data, pagination: res.meta.pagination, topics: res.meta.topics ?? [] }
  } catch (e) {
    console.warn("[insights] listing unavailable:", (e as Error).message)
    throw e
  }
}

export async function getFeaturedArticles(limit = 3): Promise<ArticleSummary[]> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  try {
    return await apiGet<ArticleSummary[]>(`/insights?featured=1&per_page=${limit}`)
  } catch {
    return []
  }
}

/** Live articles related to a service, industry, case study or the procurement centre. Empty on failure. */
export async function getRelatedArticles(type: "service" | "industry" | "case_study" | "procurement", slug = "", limit = 3): Promise<ArticleSummary[]> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  if (slug !== "" && !SLUG.test(slug)) return []
  try {
    return await apiGet<ArticleSummary[]>(`/insights?related_type=${type}${slug ? `&related_slug=${slug}` : ""}&per_page=${limit}`)
  } catch {
    return []
  }
}

export async function getArticle(slug: string): Promise<ArticleDetail | null> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  return SLUG.test(slug) ? one<ArticleDetail>(`/insights/${slug}`, "article") : null
}

export async function getTopic(slug: string, page = 1): Promise<TopicDetail | null> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  const safePage = Number.isInteger(page) && page >= 1 && page <= 500 ? page : 1
  return SLUG.test(slug) ? one<TopicDetail>(`/insights/topics/${slug}?page=${safePage}`, "topic") : null
}

export async function getTopics(): Promise<TopicSummary[]> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  try {
    return await apiGet<TopicSummary[]>("/insights/topics")
  } catch {
    return []
  }
}

export async function getAuthor(slug: string): Promise<AuthorDetail | null> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  return SLUG.test(slug) ? one<AuthorDetail>(`/insights/authors/${slug}`, "author") : null
}

export async function getLandingPage(slug: string): Promise<LandingPage | null> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  return SLUG.test(slug) ? one<LandingPage>(`/campaigns/${slug}`, "campaign page") : null
}

export async function getNewsletterTopics(): Promise<TopicRef[]> {
  "use cache"
  cacheLife("minutes")
  cacheTag("site-content")
  try {
    return await apiGet<TopicRef[]>("/newsletter/topics")
  } catch {
    return []
  }
}

/** UK long date, in UTC so server and client agree. */
export function ukDate(iso: string | null | undefined): string | null {
  if (!iso) return null
  return new Date(iso).toLocaleDateString("en-GB", { day: "numeric", month: "long", year: "numeric", timeZone: "UTC" })
}
