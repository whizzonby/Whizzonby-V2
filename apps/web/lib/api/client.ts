import "server-only"

import { env } from "@/lib/env"
import type { ApiErrorBody, ApiSuccess } from "@/types/api"

/**
 * Typed server-side client for the Laravel API.
 *
 * Requests go server-to-server (Next.js server → Laravel), so the browser never calls the
 * API directly: no CORS, and no API origin exposed to clients.
 */
export class ApiError extends Error {
  constructor(
    public readonly status: number,
    public readonly code: string,
    message: string,
    public readonly requestId: string | null = null,
    public readonly details: Record<string, string[]> | undefined = undefined,
  ) {
    super(message)
    this.name = "ApiError"
  }
}

/**
 * Runtime requests fail fast (5 s) so an outage is noticed, never cached as "missing". During
 * `next build`, many workers prerender at once and a small API can queue them, so build-time
 * requests may wait longer (default 30 s, API_BUILD_TIMEOUT_MS). A build still fails if the API
 * is really down.
 */
const TIMEOUT_MS = process.env.NEXT_PHASE === "phase-production-build"
  ? Number(process.env.API_BUILD_TIMEOUT_MS ?? 30_000)
  : 5000

async function request<T>(path: `/${string}`, init: RequestInit): Promise<T> {
  const url = `${env.apiInternalUrl}/api/v1${path}`
  let res: Response
  try {
    res = await fetch(url, { ...init, signal: AbortSignal.timeout(TIMEOUT_MS) })
  } catch (cause) {
    throw new ApiError(0, "network_error", `API unreachable: ${(cause as Error).name}`)
  }

  const body = (await res.json().catch(() => null)) as ApiSuccess<T> | ApiErrorBody | null

  if (!res.ok || body === null || !("data" in body)) {
    const err = body && "error" in body ? body.error : { code: "invalid_response", message: `HTTP ${res.status}`, details: undefined }
    throw new ApiError(res.status, err.code, err.message, body?.meta?.request_id ?? null, err.details)
  }

  return body.data
}

export function apiGet<T>(path: `/${string}`): Promise<T> {
  return request<T>(path, { headers: { Accept: "application/json" } })
}

/** GET returning the response metadata too (pagination, facets). */
export async function apiGetWithMeta<T, M>(path: `/${string}`): Promise<{ data: T; meta: M }> {
  const url = `${env.apiInternalUrl}/api/v1${path}`
  let res: Response
  try {
    res = await fetch(url, { headers: { Accept: "application/json" }, signal: AbortSignal.timeout(TIMEOUT_MS) })
  } catch (cause) {
    throw new ApiError(0, "network_error", `API unreachable: ${(cause as Error).name}`)
  }
  const body = (await res.json().catch(() => null)) as { data: T; meta: M } | ApiErrorBody | null
  if (!res.ok || body === null || !("data" in body)) {
    const err = body && "error" in body ? body.error : { code: "invalid_response", message: `HTTP ${res.status}`, details: undefined }
    throw new ApiError(res.status, err.code, err.message, null, err.details)
  }
  return body
}

/**
 * Server-to-server GET that requires the shared internal token (draft previews). Never cached.
 * Returns the full body so the caller can read metadata such as the preview's expiry.
 */
export async function apiGetInternal<T, M = Record<string, unknown>>(path: `/${string}`): Promise<{ data: T; meta: M }> {
  if (!env.internalApiToken) throw new ApiError(503, "not_configured", "Internal API token is not configured.")
  const url = `${env.apiInternalUrl}/api/v1${path}`
  const res = await fetch(url, {
    headers: { Accept: "application/json", "X-Internal-Token": env.internalApiToken },
    cache: "no-store",
    signal: AbortSignal.timeout(TIMEOUT_MS),
  }).catch((cause: Error) => {
    throw new ApiError(0, "network_error", `API unreachable: ${cause.name}`)
  })
  const body = (await res.json().catch(() => null)) as { data: T; meta: M } | ApiErrorBody | null
  if (!res.ok || body === null || !("data" in body)) {
    throw new ApiError(res.status, body && "error" in body ? body.error.code : "invalid_response", `HTTP ${res.status}`)
  }
  return body
}

/**
 * POST on behalf of a visitor. The visitor's IP is forwarded only together with the shared
 * internal token, which the API requires before it trusts X-Client-IP (rate limiting and
 * abuse prevention). Never cached.
 */
export function apiPost<T>(path: `/${string}`, body: unknown, clientIp: string | null): Promise<T> {
  const headers: Record<string, string> = { Accept: "application/json", "Content-Type": "application/json" }
  if (env.internalApiToken && clientIp) {
    headers["X-Internal-Token"] = env.internalApiToken
    headers["X-Client-IP"] = clientIp
  }
  return request<T>(path, { method: "POST", headers, body: JSON.stringify(body), cache: "no-store" })
}
