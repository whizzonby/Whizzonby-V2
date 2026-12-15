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

const TIMEOUT_MS = 5000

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
