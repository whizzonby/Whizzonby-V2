import { NextResponse, type NextRequest } from "next/server"

import { decide } from "@/lib/route-manifest"

/**
 * Request gate, run before rendering so status codes are real on the very first request.
 *
 * 1. Token gate (Sprint 4 §3.4 and §16). Draft previews (/preview/{token}) and restricted-document
 *    access links (/procurement/access/{token}) are validated against the API (HEAD with the
 *    internal token). An invalid, expired, revoked or malformed token is rewritten to a path that
 *    doesn't exist, with an explicit 404. The page validates again when it renders.
 *
 * 2. Route manifest (Sprint 6 §3.2, ADR-046). With Cache Components, a page that calls notFound()
 *    or permanentRedirect() at request time has already sent a 200 shell. So the Proxy answers
 *    from the public route manifest (cached in memory, invalidated on revalidation): managed and
 *    canonical redirects get their real status, unknown, unpublished or withdrawn dynamic paths
 *    get a real 404. If the API can't be reached, the request passes through: an outage is never
 *    reported as missing content.
 *
 * Private headers are set here as well as in next.config.ts: a proxy rewrite replaces the headers
 * configured for the original path. Tokens are never logged.
 */
const TOKEN = /^[A-Za-z0-9]{64}$/
const TIMEOUT_MS = 5000

const PRIVATE_HEADERS: Record<string, string> = {
  "Cache-Control": "private, no-store, max-age=0",
  "X-Robots-Tag": "noindex, nofollow, noarchive",
  "Referrer-Policy": "no-referrer",
}

const GATES: { pattern: RegExp; endpoint: (token: string) => string }[] = [
  { pattern: /^\/preview\/([^/]+)\/?$/, endpoint: (t) => `/preview/${t}` },
  { pattern: /^\/procurement\/access\/([^/]+)\/?$/, endpoint: (t) => `/procurement/access/${t}` },
]

async function tokenIsValid(endpoint: string): Promise<boolean> {
  const api = (process.env.API_INTERNAL_URL ?? "http://localhost:8000").replace(/\/+$/, "")
  const internal = process.env.INTERNAL_API_TOKEN ?? ""
  if (!internal) return false
  try {
    const res = await fetch(`${api}/api/v1${endpoint}`, {
      method: "HEAD",
      headers: { Accept: "application/json", "X-Internal-Token": internal },
      cache: "no-store",
      signal: AbortSignal.timeout(TIMEOUT_MS),
    })
    return res.ok
  } catch {
    return false
  }
}

function withPrivateHeaders(res: NextResponse): NextResponse {
  for (const [k, v] of Object.entries(PRIVATE_HEADERS)) res.headers.set(k, v)
  return res
}

function notFound(request: NextRequest): NextResponse {
  // A path with no route: Next.js renders the not-found page. The status is set explicitly too.
  return NextResponse.rewrite(new URL("/__invalid-link", request.url), { status: 404 })
}

export async function proxy(request: NextRequest) {
  const path = request.nextUrl.pathname

  for (const gate of GATES) {
    const match = gate.pattern.exec(path)
    if (!match) continue
    const token = match[1]
    if (TOKEN.test(token) && (await tokenIsValid(gate.endpoint(token)))) return withPrivateHeaders(NextResponse.next())
    return withPrivateHeaders(notFound(request))
  }

  const decision = await decide(path)
  if (decision.kind === "redirect") {
    // Destinations are validated by the API (internal paths only), never taken from the request.
    const target = new URL(decision.to, request.url)
    if (target.origin !== request.nextUrl.origin) return NextResponse.next()
    return NextResponse.redirect(target, decision.status)
  }
  if (decision.kind === "not-found") return notFound(request)
  // 410 Gone (retired legacy addresses): the not-found page with the Gone status.
  if (decision.kind === "gone") return NextResponse.rewrite(new URL("/__invalid-link", request.url), { status: 410 })
  return NextResponse.next()
}

export const config = {
  // Everything except Next.js internals, the API proxy routes and static files with an extension
  // that are served from /public (legacy .html paths still reach the redirect manager).
  matcher: ["/((?!_next/|api/|favicon\\.ico|icon\\.png|apple-icon\\.png|robots\\.txt|sitemap\\.xml|images/|brand/).*)"],
}
