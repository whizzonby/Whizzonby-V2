/**
 * Public route manifest cache (Sprint 6 §3.2, ADR-046).
 *
 * The API lists every published detail path and every active redirect. The Proxy keeps one copy
 * in memory (on globalThis, so the revalidation Route Handler in the same server process can drop
 * it) and uses it to answer, before rendering starts:
 *   - redirects, with their real status (301/302/307/308);
 *   - unknown or withdrawn dynamic paths, with a real 404.
 * It never turns an outage into a 404: if the manifest can't be fetched, the request passes
 * through and the page handles the failure.
 */

export type RouteManifest = {
  version: number
  paths: Set<string>
  redirects: Map<string, { to: string; status: number }>
}

type Cached = {
  manifest: RouteManifest | null
  fetchedAt: number
  pending: Promise<RouteManifest | null> | null
  /** Bumped on every invalidation; a fetch started under an older generation is discarded. */
  generation: number
}

const TTL_MS = 30_000
/** A miss triggers at most one refetch per this interval, so 404 floods can't hammer the API. */
const MISS_REFETCH_MS = 2_000
const TIMEOUT_MS = 5_000
const KEY = "__whizzonbyRouteManifest"

function store(): Cached {
  const g = globalThis as unknown as Record<string, Cached | undefined>
  g[KEY] ??= { manifest: null, fetchedAt: 0, pending: null, generation: 0 }
  g[KEY].generation ??= 0
  return g[KEY]
}

/** Called by the revalidation Route Handler: the next request fetches a fresh manifest. */
export function invalidateRouteManifest(): void {
  const s = store()
  s.manifest = null
  s.fetchedAt = 0
  // A fetch already in flight may have read the API before the change: never reuse or store it.
  s.pending = null
  s.generation += 1
}

export function normalisePath(path: string): string {
  let p = path.toLowerCase().replace(/\/+$/, "")
  if (p === "") p = "/"
  return p
}

async function fetchManifest(): Promise<RouteManifest | null> {
  const api = (process.env.API_INTERNAL_URL ?? "http://localhost:8000").replace(/\/+$/, "")
  try {
    const res = await fetch(`${api}/api/v1/site/routes`, {
      headers: { Accept: "application/json" },
      cache: "no-store",
      signal: AbortSignal.timeout(TIMEOUT_MS),
    })
    if (!res.ok) return null
    const body = (await res.json()) as { data?: { version: number; paths: string[]; redirects: { from: string; to: string; status: number }[] } }
    if (!body.data || !Array.isArray(body.data.paths)) return null
    return {
      version: body.data.version,
      paths: new Set(body.data.paths.map(normalisePath)),
      redirects: new Map(body.data.redirects.map((r) => [normalisePath(r.from), { to: r.to, status: r.status }])),
    }
  } catch {
    return null
  }
}

/** The manifest, refreshed after TTL_MS; or with forceRefresh (bounded by MISS_REFETCH_MS). Null when unavailable. */
export async function getRouteManifest(forceRefresh = false): Promise<RouteManifest | null> {
  const s = store()
  const age = Date.now() - s.fetchedAt
  const stale = s.manifest === null || age > TTL_MS || (forceRefresh && age > MISS_REFETCH_MS)
  if (!stale) return s.manifest
  if (s.pending === null) {
    const generation = s.generation
    const pending: Promise<RouteManifest | null> = fetchManifest().then((m) => {
      // Invalidated while this fetch was in flight: its result may predate the change.
      if (s.generation !== generation) return null
      if (m) {
        s.manifest = m
        s.fetchedAt = Date.now()
      }
      if (s.pending === pending) s.pending = null
      return m
    })
    s.pending = pending
  }
  const fresh = await s.pending
  // A forced refresh that failed must not fall back to the stale copy: the caller is about to
  // decide a 404, and an outage must never become "missing".
  if (forceRefresh) return fresh
  return fresh ?? s.manifest
}

/**
 * Path patterns whose existence depends on published content. Each match must be in the
 * manifest; anything else is not a content route and is left to Next.js.
 */
const DYNAMIC: RegExp[] = [
  // Coded pages that exist only while articles are live (listed in the manifest then).
  /^\/insights$/,
  /^\/newsletter$/,
  /^\/services\/[^/]+$/,
  /^\/industries\/[^/]+$/,
  /^\/our-work\/[^/]+$/,
  /^\/case-studies\/[^/]+$/,
  /^\/products\/[^/]+$/,
  /^\/insights\/topics\/[^/]+$/,
  /^\/insights\/authors\/[^/]+$/,
  /^\/insights\/(?!topics$|authors$)[^/]+$/,
  /^\/campaigns\/[^/]+$/,
]

/**
 * First path segments that belong to coded routes (app/(site)/* and root files). Any other
 * single-segment path is a CMS page ([slug]) and must be published to exist. Kept in sync with
 * the app directory by a unit test.
 */
export const RESERVED_SEGMENTS = new Set([
  "about", "case-studies", "contact", "dev", "industries", "our-approach", "our-work", "partnerships",
  "preview", "procurement", "products", "services", "insights", "campaigns", "newsletter",
  "api", "_next", ".well-known", "robots.txt", "sitemap.xml", "icon.png", "apple-icon.png", "favicon.ico",
  "opengraph-image", "twitter-image", "manifest.webmanifest", "__invalid-link",
])

export function isContentPath(path: string): boolean {
  if (DYNAMIC.some((re) => re.test(path))) return true
  const segments = path.split("/").filter(Boolean)
  return segments.length === 1 && !RESERVED_SEGMENTS.has(segments[0]) && !segments[0].includes(".")
}

export type RouteDecision =
  | { kind: "pass" }
  | { kind: "redirect"; to: string; status: number }
  | { kind: "not-found" }
  | { kind: "gone" }

/** Decides a request before rendering. Pure apart from the manifest fetch. */
export async function decide(pathname: string): Promise<RouteDecision> {
  const path = normalisePath(pathname)
  const manifest = await getRouteManifest()
  if (!manifest) return { kind: "pass" } // outage: never claim the page is missing

  const redirect = manifest.redirects.get(path)
  if (redirect) return redirect.status === 410 ? { kind: "gone" } : { kind: "redirect", to: redirect.to, status: redirect.status }
  if (!isContentPath(path) || manifest.paths.has(path)) return { kind: "pass" }

  // A miss may mean the page was published moments ago: refetch once before answering 404.
  const fresh = await getRouteManifest(true)
  if (!fresh) return { kind: "pass" }
  const r = fresh.redirects.get(path)
  if (r) return r.status === 410 ? { kind: "gone" } : { kind: "redirect", to: r.to, status: r.status }
  return fresh.paths.has(path) ? { kind: "pass" } : { kind: "not-found" }
}
