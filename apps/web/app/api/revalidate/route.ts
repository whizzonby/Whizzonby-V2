import { revalidateTag } from "next/cache"
import { timingSafeEqual } from "node:crypto"

import { env } from "@/lib/env"
import { invalidateRouteManifest } from "@/lib/route-manifest"

/**
 * Called by the Laravel API (RevalidateFrontend job) when published content changes, so
 * edits appear without waiting for the cache lifetime to expire. Requires the shared secret.
 * Only known tags are accepted.
 */
const ALLOWED_TAGS = new Set(["site-settings", "site-navigation", "site-content", "procurement"])

function secretMatches(given: string | null): boolean {
  if (!env.revalidateSecret || !given) return false
  const a = Buffer.from(given)
  const b = Buffer.from(env.revalidateSecret)
  return a.length === b.length && timingSafeEqual(a, b)
}

export async function POST(request: Request): Promise<Response> {
  if (!secretMatches(request.headers.get("x-revalidate-secret"))) {
    return Response.json({ error: "forbidden" }, { status: 403 })
  }

  const body = (await request.json().catch(() => null)) as { tags?: unknown } | null
  const tags = Array.isArray(body?.tags) ? body.tags.filter((t): t is string => typeof t === "string" && ALLOWED_TAGS.has(t)) : []
  if (tags.length === 0) {
    return Response.json({ error: "no valid tags" }, { status: 422 })
  }

  // `expire: 0`, not "max": with "max" the next visitor is served the stale page while it
  // regenerates, so withdrawn content would still be shown once (Sprint 5 §3.2, ADR-038).
  for (const tag of tags) revalidateTag(tag, { expire: 0 })
  // Published paths and redirects may have changed: the Proxy refetches the route manifest (ADR-046).
  invalidateRouteManifest()

  return Response.json({ revalidated: tags })
}
