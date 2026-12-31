import "server-only"

import { cacheLife, cacheTag } from "next/cache"

import { ApiError, apiGet } from "@/lib/api/client"
import { env } from "@/lib/env"
import type {
  AccessDescription, Capability, ComplianceCentre, ProcurementDocumentSummary, ProcurementOverview, SupplierProfile,
} from "@/types/procurement"

/*
 * Procurement centre data (Sprint 4). Cached with the "procurement" tag (revalidated by the API on
 * change) and failing closed: if the API is unavailable, sections are hidden and pages that depend
 * on verified content 404, rather than showing stale or placeholder claims.
 */

const SLUG = /^[a-z0-9]+(?:-[a-z0-9]+)*$/
const TOKEN = /^[A-Za-z0-9]{64}$/
const TIMEOUT_MS = 8000

export const EMPTY_OVERVIEW: ProcurementOverview = {
  sections: { supplier_profile: false, capabilities: false, documents: false, compliance: false, document_request: false },
  capability_statement: null, services: [], industries: [], projects: [], procurement_contact: null,
}

async function cachedGet<T>(path: `/${string}`, fallback: T, label: string): Promise<T> {
  try {
    return await apiGet<T>(path)
  } catch (e) {
    if (!(e instanceof ApiError && e.status === 404)) console.warn(`[procurement] ${label} unavailable:`, (e as Error).message)
    return fallback
  }
}

export async function getProcurementOverview(): Promise<ProcurementOverview> {
  "use cache"
  cacheLife("minutes")
  cacheTag("procurement", "site-content")
  return cachedGet("/procurement/overview", EMPTY_OVERVIEW, "overview")
}

/** Null until the registered legal name is verified and published (the page then 404s). */
export async function getSupplierProfile(): Promise<SupplierProfile | null> {
  "use cache"
  cacheLife("minutes")
  cacheTag("procurement", "site-settings", "site-content")
  return cachedGet<SupplierProfile | null>("/procurement/profile", null, "profile")
}

export async function getCapabilities(): Promise<Capability[]> {
  "use cache"
  cacheLife("minutes")
  cacheTag("procurement", "site-content")
  return cachedGet<Capability[]>("/procurement/capabilities", [], "capabilities")
}

export async function getProcurementDocuments(): Promise<ProcurementDocumentSummary[]> {
  "use cache"
  cacheLife("minutes")
  cacheTag("procurement")
  return cachedGet<ProcurementDocumentSummary[]>("/procurement/documents", [], "documents")
}

/** Null when nothing compliance-related is published (the page then 404s). */
export async function getComplianceCentre(): Promise<ComplianceCentre | null> {
  "use cache"
  cacheLife("minutes")
  cacheTag("procurement")
  return cachedGet<ComplianceCentre | null>("/procurement/compliance", null, "compliance")
}

export function isSlug(value: string | null | undefined): value is string {
  return typeof value === "string" && value.length <= 100 && SLUG.test(value)
}

export function isAccessToken(value: string | null | undefined): value is string {
  return typeof value === "string" && TOKEN.test(value)
}

// ── Uncached, server-to-server calls for restricted access (never cached, never logged) ──

function internalHeaders(extra: Record<string, string> = {}): Record<string, string> {
  return { Accept: "application/json", "X-Internal-Token": env.internalApiToken, ...extra }
}

/** Describes an access link for its holder. Null for any invalid, expired or revoked token. */
export async function describeAccess(token: string, session: string | null): Promise<AccessDescription | null> {
  if (!isAccessToken(token) || !env.internalApiToken) return null
  try {
    const res = await fetch(`${env.apiInternalUrl}/api/v1/procurement/access/${token}`, {
      headers: internalHeaders(session ? { "X-Access-Session": session } : {}),
      cache: "no-store",
      signal: AbortSignal.timeout(TIMEOUT_MS),
    })
    if (!res.ok) return null
    const body = (await res.json()) as { data: AccessDescription }
    return body.data
  } catch {
    return null
  }
}

/** POSTs to an access sub-endpoint (code, verify). Returns the status and JSON body. */
export async function postAccess(token: string, action: "code" | "verify", payload: Record<string, string> = {}): Promise<{ status: number; body: unknown }> {
  if (!isAccessToken(token) || !env.internalApiToken) return { status: 404, body: null }
  try {
    const res = await fetch(`${env.apiInternalUrl}/api/v1/procurement/access/${token}/${action}`, {
      method: "POST",
      headers: internalHeaders({ "Content-Type": "application/json" }),
      body: JSON.stringify(payload),
      cache: "no-store",
      signal: AbortSignal.timeout(TIMEOUT_MS),
    })
    return { status: res.status, body: await res.json().catch(() => null) }
  } catch {
    return { status: 503, body: null }
  }
}

/** Fetches a PDF from the API for streaming to the visitor. Null on any failure. */
export async function fetchDocumentFile(path: `/${string}`, extraHeaders: Record<string, string> = {}): Promise<Response | null> {
  try {
    const res = await fetch(`${env.apiInternalUrl}/api/v1${path}`, {
      headers: { Accept: "application/pdf", ...(env.internalApiToken ? { "X-Internal-Token": env.internalApiToken } : {}), ...extraHeaders },
      cache: "no-store",
      signal: AbortSignal.timeout(30000),
    })
    if (!res.ok || res.headers.get("content-type") !== "application/pdf" || !res.body) return null
    return res
  } catch {
    return null
  }
}

export function formatBytes(bytes: number): string {
  if (bytes < 1024 * 1024) return `${Math.max(1, Math.round(bytes / 1024))} KB`
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`
}

export function formatDate(iso: string | null | undefined): string | null {
  if (!iso) return null
  const d = new Date(iso.length === 10 ? `${iso}T12:00:00Z` : iso)
  return Number.isNaN(d.getTime()) ? null : new Intl.DateTimeFormat("en-GB", { day: "numeric", month: "long", year: "numeric", timeZone: "Europe/London" }).format(d)
}
