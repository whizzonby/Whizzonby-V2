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
  ) {
    super(message)
    this.name = "ApiError"
  }
}

const TIMEOUT_MS = 5000

export async function apiGet<T>(path: `/${string}`): Promise<T> {
  const url = `${env.apiInternalUrl}/api/v1${path}`
  let res: Response
  try {
    res = await fetch(url, {
      headers: { Accept: "application/json" },
      signal: AbortSignal.timeout(TIMEOUT_MS),
    })
  } catch (cause) {
    throw new ApiError(0, "network_error", `API unreachable: ${(cause as Error).name}`)
  }

  const body = (await res.json().catch(() => null)) as ApiSuccess<T> | ApiErrorBody | null

  if (!res.ok || body === null || !("data" in body)) {
    const err = body && "error" in body ? body.error : { code: "invalid_response", message: `HTTP ${res.status}` }
    throw new ApiError(res.status, err.code, err.message, body?.meta?.request_id ?? null)
  }

  return body.data
}
