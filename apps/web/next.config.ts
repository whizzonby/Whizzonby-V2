import type { NextConfig } from "next"

const isDev = process.env.NODE_ENV !== "production"
const indexable = process.env.SITE_ENV === "production" && process.env.SITE_INDEXABLE === "true"

/**
 * Content Security Policy for the public site.
 *
 * The site is largely prerendered, so a per-request nonce (which forces dynamic rendering)
 * isn't used. 'unsafe-inline' is allowed for scripts because Next.js injects inline
 * bootstrap scripts. This is mitigated by: no user-generated HTML in Sprint 1, JSON-LD
 * escaping, no third-party script origins, and strict object-src, base-uri, form-action and
 * frame-ancestors. Moving to hashes or nonces is tracked in docs/security/SECURITY_BASELINE.md.
 */
const csp = [
  "default-src 'self'",
  `script-src 'self' 'unsafe-inline'${isDev ? " 'unsafe-eval'" : ""}`,
  "style-src 'self' 'unsafe-inline'",
  "img-src 'self' data: blob:",
  "font-src 'self'",
  `connect-src 'self'${isDev ? " ws: http://localhost:*" : ""}`,
  "frame-ancestors 'none'",
  "form-action 'self'",
  "base-uri 'self'",
  "object-src 'none'",
  ...(isDev ? [] : ["upgrade-insecure-requests"]),
].join("; ")

const securityHeaders = [
  { key: "Content-Security-Policy", value: csp },
  { key: "X-Content-Type-Options", value: "nosniff" },
  { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
  { key: "X-Frame-Options", value: "DENY" },
  { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()" },
  { key: "Cross-Origin-Opener-Policy", value: "same-origin" },
  ...(isDev ? [] : [{ key: "Strict-Transport-Security", value: "max-age=31536000; includeSubDomains" }]),
  // Belt and braces with robots.txt and the <meta name="robots"> tag.
  ...(indexable ? [] : [{ key: "X-Robots-Tag", value: "noindex, nofollow" }]),
]

const nextConfig: NextConfig = {
  cacheComponents: true,
  // Optional cap on build workers (NEXT_BUILD_CPUS), for small build machines or a small API.
  ...(process.env.NEXT_BUILD_CPUS ? { experimental: { cpus: Number(process.env.NEXT_BUILD_CPUS) } } : {}),
  partialPrefetching: true,
  output: "standalone",
  /**
   * Image optimisation needs sharp's native libvips libraries, which sharp loads at runtime and
   * file tracing doesn't detect. Without them the standalone server silently serves original,
   * unoptimised images (found in Sprint 2 Lighthouse testing). Applies to the Linux image too.
   */
  outputFileTracingIncludes: {
    "/*": ["./node_modules/.pnpm/@img+*/node_modules/@img/**/*"],
  },
  poweredByHeader: false,
  reactStrictMode: true,
  images: {
    // Only local images: production images are never hotlinked from photography sites.
    remotePatterns: [],
    formats: ["image/avif", "image/webp"],
  },
  /**
   * Uploaded website images are served by the Laravel media endpoint. Proxying /media keeps
   * them same-origin in development, matching production, where Nginx routes /media to Laravel.
   */
  async rewrites() {
    const api = (process.env.API_INTERNAL_URL ?? "http://localhost:8000").replace(/\/+$/, "")
    return [{ source: "/media/:path*", destination: `${api}/media/:path*` }]
  },
  async headers() {
    return [
      { source: "/:path*", headers: securityHeaders },
      // Filtered or paginated portfolio URLs (Sprint 3 §40): crawlable links, but never indexed.
      ...["service", "industry", "classification", "technology", "status", "q", "page"].map((key) => ({
        source: "/our-work",
        has: [{ type: "query" as const, key }],
        headers: [{ key: "X-Robots-Tag", value: "noindex, follow" }],
      })),
      // Paginated or filtered Insights listings (Sprint 6 §13): crawlable, never indexed.
      ...["/insights", "/insights/topics/:slug"].flatMap((source) => ["page", "type"].map((key) => ({
        source,
        has: [{ type: "query" as const, key }],
        headers: [{ key: "X-Robots-Tag", value: "noindex, follow" }],
      }))),
      // Newsletter confirmation, preferences and unsubscribe links carry personal tokens (Sprint 6 §21).
      {
        source: "/newsletter/:step(confirm|preferences|unsubscribe)",
        headers: [
          { key: "Cache-Control", value: "private, no-store, max-age=0" },
          { key: "X-Robots-Tag", value: "noindex, nofollow, noarchive" },
          { key: "Referrer-Policy", value: "no-referrer" },
        ],
      },
      // Secure document access links (Sprint 4 §16): never cached, indexed or leaked through referrers.
      {
        source: "/procurement/access/:path*",
        headers: [
          { key: "Cache-Control", value: "private, no-store, max-age=0" },
          { key: "X-Robots-Tag", value: "noindex, nofollow, noarchive" },
          { key: "Referrer-Policy", value: "no-referrer" },
        ],
      },
      // Draft previews (Sprint 3 §33): never cached by browsers or proxies, never indexed.
      {
        source: "/preview/:path*",
        headers: [
          { key: "Cache-Control", value: "private, no-store, max-age=0" },
          { key: "X-Robots-Tag", value: "noindex, nofollow, noarchive" },
          { key: "Referrer-Policy", value: "no-referrer" },
        ],
      },
    ]
  },
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
}

export default nextConfig
