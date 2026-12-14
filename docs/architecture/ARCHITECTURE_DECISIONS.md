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
**Accepted (product owner decision, 14 Dec 2026).** The UI uses the spec palette. The existing violet and black logo is used unchanged and is the only violet element. A formal logo review is recommended. See [../design/BRAND_GUIDELINES.md](../design/BRAND_GUIDELINES.md).

### ADR-014: Fonts: Manrope (headings) and Inter (body)
**Accepted.** Both are SIL OFL. They are self-hosted through `next/font` (downloaded at build, served from our origin). Two families only. Filament keeps its bundled local Inter, so no external font CDN is used.
