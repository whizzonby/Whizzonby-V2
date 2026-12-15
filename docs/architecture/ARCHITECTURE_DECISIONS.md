# Architecture Decision Records

Short ADRs. Status values: *Accepted* or *Superseded*.

---

### ADR-001: Modular monolith plus a separate Next.js frontend
**Accepted.** One Laravel application with explicit modules (`app/Modules/*`), plus one Next.js app. No microservices, Kubernetes or message brokers. This matches team size and the spec, and keeps transactions simple. Modules can be extracted later if scale ever demands it (unlikely).

### ADR-002: Monorepo layout `apps/web`, `apps/backend`, `infrastructure`, `docs`
**Accepted.** Follows the spec. **Deviations:**
- `apps/web` has no `features/` or `hooks/` directories yet, because no code needs them (spec: "do not introduce abstraction layers that provide no practical value"). They will be created with the first feature module.
- `apps/web/styles/` is not used. Tokens live in `app/globals.css` (Tailwind 4 CSS-first config).
- `brand-assets/` (repository root) holds the original logo files as the source of truth.

### ADR-003: Versions
**Accepted.** Latest stable, mutually compatible releases on 14 Dec 2026: Laravel 13.46, Filament 5.12, spatie/laravel-permission 8.6, Pest 4.7, Larastan 3.16, Next.js 16.5.1, React 19.3, Tailwind 4.3, TypeScript 5 (create-next-app default; TS 7 not adopted yet because the Next.js toolchain pins 5.x).
**PHP 8.3** everywhere (local Herd, Docker, CI). Pest 5 needs PHP 8.4, so Pest 4 is used. Upgrade to PHP 8.4 and Pest 5 together later.

### ADR-004: shadcn/ui on **Radix** primitives
**Accepted.** shadcn v4 defaults to Base UI. The spec requires Radix, so the project was initialised with `--base radix`. Components are restyled (square-ish 4px radius, navy and blue solid fills, underline tabs, no glows). See [../design/DESIGN_SYSTEM.md](../design/DESIGN_SYSTEM.md).

### ADR-005: Next.js Cache Components (`'use cache'` + `cacheLife`)
**Accepted.** Next 16 enables Cache Components by default. Site data is fetched in `lib/site-data.ts` with `cacheLife("minutes")` and `cacheTag`. On API failure it returns **empty** settings and navigation (fail closed), so builds and pages never block on the API.

### ADR-006: Same-origin, server-to-server API access
**Accepted.** The browser never calls Laravel directly. Next.js calls `API_INTERNAL_URL`, and production uses one Nginx origin. Result: no CORS, no exposed API host, and no tokens in the browser. Sanctum was **removed** in Sprint 1 because no authenticated API consumer exists yet. It will be reintroduced when one does (e.g. a client portal).

### ADR-007: Settings as code-registered key/values with verification flags
**Accepted.** `SettingsRegistry` (code) defines which keys exist and which can ever be public. Each DB row carries `is_verified` and `is_public`. Publishing requires `settings.verify`, separate from `settings.update`. Editing a value automatically clears its verification. This implements the spec's credibility rule: unverified information stays unpublished.

### ADR-008: Custom audit log instead of a package
**Accepted.** ~150 lines (`AuditLogger`, `Auditable` trait, `RecordSecurityEvents`). Gives us redaction, request correlation IDs, and immutability enforced at model level, with no package lock-in. Retention is handled with `MassPrunable`.

### ADR-009: No `Gate::before` super-admin bypass
**Accepted.** The Super Administrator holds every permission explicitly instead. A `Gate::before` returning `true` would override "never" rules (audit logs immutable, no account deletion, no self-role-change).

### ADR-010: Filament built-in MFA (TOTP + recovery codes), mandatory
**Accepted.** `AppAuthentication::make()->recoverable()`, `isRequired: true` outside `APP_ENV=local` (and on by default locally too). Secrets are encrypted at rest. Email-code MFA is not enabled, to avoid relying on email delivery for a second factor.

### ADR-011: Static CSP for the public site (no nonces yet)
**Accepted, with a tracked risk.** Nonce-based CSP forces dynamic rendering of every page. Sprint 1 uses a static CSP with `script-src 'self' 'unsafe-inline'` (no third-party origins). Revisit when user-generated content or third-party scripts arrive. See [../security/SECURITY_BASELINE.md](../security/SECURITY_BASELINE.md).

### ADR-012: Database-backed sessions; Redis for cache and queues
**Accepted.** Sessions live in PostgreSQL, so deactivating an administrator can delete their sessions immediately. Redis is the cache and queue backend in Docker and production. For a local Herd setup without Redis, `.env` may use the `database` cache and queue drivers (done on the author's machine in Sprint 1; see the report).

### ADR-013: Existing logo retained; navy UI palette
**Accepted (product owner decision, 14 Dec 2026).** The UI uses the spec palette. The existing violet and black logo is used unchanged. *Amended in Sprint 2:* restrained violet accents (decorative rules and markers; accessible ink shades for small text) echo the mark. A formal logo review is recommended. See [../design/BRAND_GUIDELINES.md](../design/BRAND_GUIDELINES.md).

### ADR-014: Fonts: Manrope (headings) and Inter (body)
**Accepted.** Both are SIL OFL. They are self-hosted through `next/font` (downloaded at build, served from our origin). Two families only. Filament keeps its bundled local Inter, so no external font CDN is used.

### ADR-015: Services as a dedicated module, not generic CMS pages (Sprint 2)
**Accepted.** Seven services with structured fields (challenges, capabilities, deliverables, technologies, FAQs, related services) power the service pages, mega menu, footer, JSON-LD and the enquiry categories. A fixed slug allowlist (`Service::APPROVED_SLUGS`) keeps URLs stable; navigation items link to services by ID (`restrictOnDelete`).

### ADR-016: Typed page sections instead of free-form HTML (Sprint 2)
**Accepted.** CMS pages store a JSONB array of eight section types validated against a schema (`ContentSections`). Rich text is sanitised on save. This keeps layouts on-brand and accessible, and removes a stored-XSS vector. Bespoke editorial pages (Home, About, Approach, Partnerships, Contact) stay in code.

### ADR-017: Enquiries through a server action and internal token (Sprint 2)
**Accepted.** The browser posts to a Next.js server action, which calls Laravel server-to-server, forwarding the visitor IP in `X-Client-IP` with `X-Internal-Token`. The form works without JavaScript (progressive enhancement), and there is still no public CORS API.

### ADR-018: Media served by Laravel from a private disk (Sprint 2)
**Accepted.** Uploads are re-encoded, stored privately under UUID names, and exposed only when marked public via `/media/{uuid}.{ext}` (Next.js rewrite locally; Nginx location in production). Lets the same code serve from local disk or S3 without a public bucket.

### ADR-019: Two-layer cache invalidation (Sprint 2)
**Accepted.** Laravel bumps a content version key (`PublicContent::bump()`) on any content change, and optionally queues a call to Next.js `/api/revalidate` with a tag allowlist and shared secret. Without the webhook, pages refresh within the `cacheLife("minutes")` window.

### ADR-020: `sharp` as an explicit dependency with traced native libraries (Sprint 2)
**Accepted.** Lighthouse testing found the standalone server silently serving unoptimised JPEGs because sharp's native libvips DLLs weren't copied by file tracing. `sharp` is now a direct dependency and `outputFileTracingIncludes` copies `@img/*`. Result: hero images went from about 116 KB JPEG to about 5–30 KB AVIF.

### ADR-021: Portfolio claims are approved by fingerprint (Sprint 3)
**Accepted.** At approval, a SHA-256 of a record's material claims (text, classification, status, technologies, services, industries and publication-permitted media) is stored. Any later change that alters the fingerprint resets the record to Draft. The public read model also checks the fingerprint, so claims changed by any route (including direct SQL) are never shown unapproved. *Chosen behaviour:* the record is safely unpublished rather than keeping the last approved version live. That is simpler, and impossible to get wrong; snapshotting approved versions can be added later.

### ADR-022: One publication workflow service, separate permissions per step (Sprint 3)
**Accepted.** `PublicationWorkflow` is the only code that changes `publication_status`. Model hooks refuse any other change, even for a Super Administrator. Seven permissions (create, update, review, approve, publish, archive, evidence) map to the spec's separation of duties. Content Managers prepare and publish; only Administrators approve claims; Business Development can read evidence.

### ADR-023: A single cached public snapshot for the portfolio (Sprint 3)
**Accepted.** `PublicPortfolio` builds one snapshot of every visible project, case study, product and permitted media item, cached under the shared content version key. Listings, filters, search, facets, related content, the sitemap, navigation and public media access all read it, so visibility is decided in one place. In-memory filtering is appropriate for a portfolio of tens of records; revisit if it grows into the hundreds.

### ADR-024: Canonical routes for related content (Sprint 3)
**Accepted.** A project with a published case study is presented by the case study: `/our-work/{slug}` returns a 308 redirect and is omitted from the sitemap. Products describe what a product does and link to the case study for how it was built. Filtered `/our-work` URLs are `noindex, follow` with the canonical at `/our-work`. Empty portfolio sections return 404 and are dropped from navigation and the sitemap.

### ADR-025: Expiring, hashed preview tokens redeemable only by the web server (Sprint 3)
**Accepted.** Draft previews use 256-bit tokens stored as SHA-256 hashes, valid for 30 minutes, bound to one record (or the portfolio layout), and invalid once the issuing administrator is deactivated. The preview API requires the internal token, so only the Next.js server can redeem them. Preview pages are rendered per request, `noindex`, `no-store`, without social metadata, and their images bypass the image optimiser cache.

### ADR-026: SVG diagrams through an allowlist sanitiser and `<img>` (Sprint 3)
**Accepted.** SVG uploads are rebuilt from an element and attribute allowlist (no scripts, handlers, `foreignObject`, external references, DOCTYPE or entities), served with a sandboxing CSP and rendered via `<img>`, where browsers never execute SVG scripts. Mermaid sources are rendered offline by trusted tooling; no diagram code runs in visitors' browsers.

### ADR-027: Revalidation never blocks a save (Sprint 3)
**Accepted.** `RevalidateFrontend` retries on a real queue but only logs on the synchronous driver, so an unavailable frontend can't make an administrator's save fail. Tests disable revalidation entirely. They had previously, and silently, depended on a running dev server.

### ADR-028: Mobile performance: measure applied throttling as well as simulated (Sprint 3)
**Accepted.** Lighthouse's default mobile mode *simulates* throttling (Lantern) from an unthrottled trace. On this site the observed LCP equals the first paint, and Lantern attributes ~3 s of "render delay" to JavaScript evaluation that, in the observed trace, happens after the hero has already painted. Both modes are now reported: simulated (comparable with Sprint 2) and **applied** (`--throttling-method=devtools`, real 150 ms RTT, 1.6 Mbps, 4× CPU). Changes made: web fonts are no longer preloaded (they competed with the stylesheet and hero; `display: swap` plus metric-matched fallbacks keep CLS at 0); the toaster and tooltip providers moved off the public layout; the mobile menu's dialog and accordion load on demand. No content was removed.

### ADR-029: Page metadata must not depend on searchParams (Sprint 3)
**Accepted.** In Next.js 16 metadata that reads `searchParams` is streamed into `<body>`, even for crawlers, where description, canonical and robots tags may be ignored. Listing pages use static metadata; filtered or paginated URLs keep the canonical and get `X-Robots-Tag: noindex, follow` from a header rule in `next.config.ts`.
