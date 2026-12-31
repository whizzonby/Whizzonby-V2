/**
 * Runs once when the Next.js server starts (Sprint 6 §3.2). Loads the public route manifest
 * straight away, so the very first visitor after a deploy or restart gets real 404 and redirect
 * statuses instead of waiting on (or timing out) the first manifest fetch. If the API isn't up
 * yet, nothing happens: the Proxy fetches on demand and never turns an outage into a 404.
 */
export async function register(): Promise<void> {
  if (process.env.NEXT_RUNTIME !== "nodejs") return
  const { getRouteManifest } = await import("./lib/route-manifest")
  void getRouteManifest().catch(() => null)
}
