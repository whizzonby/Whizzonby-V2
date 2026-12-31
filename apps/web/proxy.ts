import { NextResponse, type NextRequest } from "next/server"

/**
 * Token gate (Sprint 4 §3.4 and §16).
 *
 * Draft previews (/preview/{token}) and restricted-document access links
 * (/procurement/access/{token}) are rendered per request inside a Suspense boundary. With
 * streaming, a page that calls notFound() after the shell has been sent can only show the 404
 * UI: the HTTP status has already gone out as 200. So the token is validated here, before
 * rendering starts. An invalid, expired, revoked or malformed token is rewritten to a path that
 * doesn't exist, with an explicit 404 status, so the visitor sees the normal not-found page and
 * clients and crawlers get a real 404.
 *
 * The check is a HEAD request to the same API endpoint the page uses, with the internal token, so
 * the rules (expiry, revocation, issuer deactivation) live in one place: the API. The page
 * validates again when it renders, so a token that expires between the two checks still fails closed.
 *
 * Privacy headers are set here as well as in next.config.ts: a proxy rewrite replaces the
 * headers configured for the original path. Tokens are never logged.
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

export async function proxy(request: NextRequest) {
  const path = request.nextUrl.pathname
  for (const gate of GATES) {
    const match = gate.pattern.exec(path)
    if (!match) continue
    const token = match[1]
    if (TOKEN.test(token) && (await tokenIsValid(gate.endpoint(token)))) return withPrivateHeaders(NextResponse.next())
    // A path with no route: Next.js renders the not-found page. The status is set explicitly too.
    return withPrivateHeaders(NextResponse.rewrite(new URL("/__invalid-link", request.url), { status: 404 }))
  }
  return NextResponse.next()
}

export const config = {
  matcher: ["/preview/:token*", "/procurement/access/:token*"],
}
