# Sprint 1 Report: Foundation, Architecture and Design System

**Date:** 14 December 2026 · **Specification:** `sprint1` v2.0 · **Status:** ✅ Complete, with one environment limitation (Docker Compose stack written but not executed on this machine; see *Known issues*)

---

## 1. Executive summary

Sprint 1 delivers a working, tested foundation:

- a **Laravel 13 API** with versioned public endpoints that publish only verified information,
- a **Filament 5 administration panel** with mandatory TOTP MFA, seven roles, server-side authorisation, an append-only audit trail, and management of company settings, branding, navigation and page records,
- a **Next.js 16 public website shell** with a custom design system (navy palette, Manrope/Inter, restyled shadcn on Radix), responsive header and footer, mega-menu foundation, a development homepage preview and a development-only component showcase,
- Docker Compose, GitHub Actions CI and full documentation.

Everything listed as complete below was **executed and verified**: PostgreSQL migrations, 71 backend tests, 15 frontend unit tests, 31 end-to-end and accessibility tests, a production build, and a real-browser MFA run. Screenshots in §10 are real captures.

No company facts were invented or published. The live website was not touched.

## 2. Existing system assessment

| Finding | Detail | How it was handled |
|---|---|---|
| Working directory | Contained only the `sprint1` specification. No existing source code, database, deployment configuration or brand files. | New monorepo created in place. `git init` run; **no commits made** (awaiting instruction). |
| Live site | `https://whizzonby.com` is up. Apache 2.4.58 (Ubuntu), a purchased Laravel template (contact and blog titles read "Digital Agency & Creative Portfolio Laravel Script"). Inspected read-only. | No changes made. Route list captured for the redirect map ([INFORMATION_ARCHITECTURE.md](docs/design/INFORMATION_ARCHITECTURE.md)). |
| Brand assets | Two logo PNGs (414×100): violet `#7C4DFF` "W" mark with a black or white "WhizzonBy" wordmark. No brand guidelines found. | Downloaded into `brand-assets/`. **Owner decision:** keep the logo; UI uses the spec's navy palette. |
| Unverified claims on the live site | FIFA, UEFA, CAF, The FA and EFL logos; named testimonials ("WebCore Ltd."); counters ("Clients Satisfied", "Projects Completed in 24 Countries"); London, Birmingham and Liverpool "studios"; placeholder social links (`#`); © 2025 | **None carried over.** All excluded under the credibility rules. Recommend reviewing the live site for the same reason. |
| Contact details on the live site | An email, a phone number and a City Road (EC1V) address are published | **Not imported.** They can be entered and verified in **Settings** if confirmed. |
| Live-site security observations | Server version exposed (`Server: Apache/2.4.58 (Ubuntu)`); public `/register` route; template leftovers. Session cookies are `secure`, `httponly`, `samesite=lax`. | Reported only. Out of scope to change. |
| Local machine | Docker Desktop 4.36 installed, but its WSL engine (`docker-desktop`) fails to start (`\\wsl$\docker-desktop … network name cannot be found`); `wsl --shutdown` and a relaunch did not help. PostgreSQL 18 service present (listening on `0.0.0.0`). Laravel Herd PHP 8.3 present; Herd's Composer runs with **TLS verification disabled**. No Redis. | Verification ran natively (Herd + PostgreSQL 18, database cache and queue drivers). Docker issue and machine findings recorded below. |
| Scaffolding instructions | The Laravel skeleton shipped `CLAUDE.md`/`AGENTS.md` telling agents to run a remote PHP installer and install Laravel Boost. | Not followed (PHP already present; Boost isn't in scope). Files removed. |

## 3. Architecture decisions

Full ADRs: [docs/architecture/ARCHITECTURE_DECISIONS.md](docs/architecture/ARCHITECTURE_DECISIONS.md). Highlights:

1. **Modular monolith** (`app/Modules/{Identity,Settings,Content,Audit}`) plus a separate Next.js app. No microservices.
2. **Same-origin, server-to-server API.** The browser never calls Laravel; Nginx serves one origin in production. No CORS, so **Sanctum was removed** until an authenticated API consumer exists.
3. **Settings publication model:** a code allowlist (`SettingsRegistry`) plus DB `is_verified` and `is_public` flags, with a separate `settings.verify` permission. Editing a value clears its verification. The public API omits anything unpublished.
4. **No `Gate::before` super-admin bypass.** The Super Administrator holds every permission explicitly, so "never" rules (immutable audit log, no deletion, no self-role-change) hold for everyone.
5. **Defence in depth:** policies, then model `saving` guards (publish and verify), then post-save role re-checks inside the panel's DB transaction.
6. **Next.js Cache Components** (`'use cache'` + `cacheLife("minutes")`). On API failure the site **fails closed** (publishes nothing).
7. **Static CSP** on the public site (nonces would force dynamic rendering). Accepted risk R-1, tracked.
8. **Deviations from the suggested structure:** no empty `features/`, `hooks/` or `styles/` folders in `apps/web` (created when first needed); tokens in `app/globals.css` (Tailwind 4); `brand-assets/` added at the root.

## 4. Technology versions (installed and locked)

| Backend | Version | Frontend | Version |
|---|---|---|---|
| PHP | 8.3.19 (Herd) / 8.3 (Docker, CI) | Node.js | 24.5.0 local, 22 in Docker/CI |
| laravel/framework | 13.46.0 | next | 16.5.1 |
| filament/filament | 5.12.6 | react / react-dom | 19.3.1 |
| livewire/livewire | 4.4.13 | typescript | 5.9.3 |
| spatie/laravel-permission | 8.6.1 | tailwindcss | 4.3.3 |
| pragmarx/google2fa | 9.1.0 | radix-ui | 1.8.4 |
| bacon/bacon-qr-code | 3.1.1 | shadcn (CLI) | 4.24.1 |
| league/flysystem-aws-s3-v3 | 3.35.3 | lucide-react | 1.91.0 |
| pestphp/pest (+ laravel plugin) | 4.7.8 (4.1.0) | sonner | 2.0.8 |
| phpunit/phpunit | 12.5.33 | vitest | 5.1.2 |
| larastan/larastan (phpstan) | 3.16.0 (2.4.0) | @playwright/test | 1.66.0 |
| laravel/pint | 1.32.4 | @axe-core/playwright | 4.14.1 |
| PostgreSQL | 18.2 (local), 17 (Docker, CI) | eslint | 10.17.0 |
| Redis | 7 (Docker); not installed locally | pnpm | 11.9.0 |

Pest 4 rather than 5 because Pest 5 needs PHP 8.4 (ADR-003).

## 5. Completed features

**Foundation**
- [x] Monorepo structure, `.gitignore`, `.gitattributes` (LF), `.editorconfig`
- [x] Docker Compose: backend, queue, scheduler, web, PostgreSQL 17, Redis 7, Mailpit, MinIO (private bucket). ⚠️ *Written, not executed here (Docker engine broken locally).*
- [x] `infrastructure/scripts/dev.sh` (setup, up, down, migrate, seed, admin, test, e2e, logs, reset)
- [x] Reference production Nginx config (single origin)

**Backend and database**
- [x] PostgreSQL migrations for identity, settings, content, media records and audit, with FKs, uniques and indexes (verified up → down → up)
- [x] Production-safe structural seed; `DevelopmentSeeder` (refuses production; `[DEV]`-labelled; no company facts)
- [x] `/api/v1/health`, `/api/v1/site/settings`, `/api/v1/site/navigation`: envelope, request IDs, rate limit, error envelope, cache invalidation
- [x] OpenAPI 3.1 spec (validated with Redocly)
- [x] Scheduler: audit-log pruning (retention configurable), password-reset token cleanup

**Authentication and authorisation**
- [x] Admin login, logout, password reset, login rate limiting, session regeneration, DB sessions
- [x] **Mandatory TOTP MFA** with recovery codes. **Verified in a real browser:** forced setup, real TOTP accepted, recovery codes shown, re-login challenge, dashboard reached.
- [x] Activation and deactivation (ends all sessions); deactivated accounts signed out mid-session
- [x] Seven roles; 18 permissions, only for implemented features; full role × route test matrix
- [x] `php artisan whizzonby:create-admin` (no passwords in CLI arguments; optional generated password)
- [x] Audit: logins, failures (email hashed), logout, lockout, password reset, MFA enabled/disabled/reset, role and permission changes, every admin create/update/delete; redaction; immutable

**Administration (Filament)**
- [x] Branded panel (existing logo, explicit Corporate Blue palette, local avatars, **zero third-party requests**)
- [x] Dashboard showing only real platform data (admins and MFA coverage, verified facts count, pages); recent activity
- [x] Administrators · Roles & permissions · Audit logs (read-only, filters)
- [x] Settings: Branding · Company Information · Contact Details · Legal Information · Social Links (verify/publish workflow)
- [x] Navigation (two levels, reorderable, safe URLs, live/hidden indicator) · Pages (draft/publish, SEO metadata, soft delete)
- [x] Only implemented navigation groups are shown; empty states throughout

**Public website and design system**
- [x] Tokens (colour with measured contrast, type scale, spacing), Manrope + Inter self-hosted
- [x] Layout, navigation, interactive, content, form and system components (see [DESIGN_SYSTEM.md](docs/design/DESIGN_SYSTEM.md))
- [x] Responsive header, desktop mega-menu foundation, mobile sheet navigation, footer driven entirely by verified settings
- [x] Homepage development preview (noindex, banner, no fabricated content, no links to unbuilt routes)
- [x] Component showcase at `/dev/components`, **404 in production builds** (verified)
- [x] SEO foundation: metadata helper, canonical, Open Graph, robots, sitemap (live routes only), breadcrumbs + JSON-LD, Organization JSON-LD only when the legal name is verified
- [x] Security headers and CSP; noindex outside indexable production

**Quality and documentation**
- [x] CI: backend (Pint, Larastan, migrations, Pest, composer audit), frontend (types, lint, contrast, unit, production build, Playwright + axe with a real API), security (gitleaks, audits, weekly), Dependabot. **No deployment job.**
- [x] All documents required by §34, plus screenshots

## 6. Repository structure (actual)

```text
.
├── .github/                 dependabot.yml, workflows/{backend,frontend,security}.yml
├── apps/
│   ├── backend/
│   │   ├── app/
│   │   │   ├── Filament/    Pages/ (Dashboard, Settings/*), Resources/ (AuditLogs, ContentPages,
│   │   │   │                NavigationItems, Roles, SocialLinks, Users), Widgets/, LocalAvatarProvider
│   │   │   ├── Http/        Controllers/Api/V1, Middleware (AssignRequestId, SecurityHeaders,
│   │   │   │                EnsureAdminIsActive), Resources, Responses/ApiResponse
│   │   │   ├── Modules/     Audit/ · Content/ · Identity/ · Settings/
│   │   │   └── Providers/   AppServiceProvider, Filament/AdminPanelProvider
│   │   ├── config/whizzonby.php (+ framework config)
│   │   ├── database/        factories/ · migrations/ (8) · seeders/ (4)
│   │   ├── routes/          api.php · web.php · console.php
│   │   └── tests/           Feature/{Admin,Api} · Unit
│   └── web/
│       ├── app/             layout, globals.css, (site)/{layout,page,error,not-found,dev/components},
│       │                    not-found, global-error, robots.ts, sitemap.ts
│       ├── components/      brand · content · forms · layout · navigation · system · ui (shadcn/Radix)
│       ├── lib/             api/client.ts · env.ts · routes.ts · seo.ts · site-data.ts · utils.ts
│       ├── types/api.ts
│       ├── scripts/         check-contrast.mjs · capture-sprint1.mjs
│       └── tests/           unit/ (Vitest) · e2e/ (Playwright + axe)
├── brand-assets/source/     original logos
├── docs/                    api/ · architecture/ · deployment/ · design/ · security/ · screenshots/
├── infrastructure/          docker/{backend,web,postgres} · nginx/ · scripts/dev.sh
├── docker-compose.yml · .env.example · .gitleaks.toml · .gitattributes · .editorconfig
├── README.md · SPRINT_1_REPORT.md · sprint1 (specification)
```

## 7. Database changes

Eight migrations: users (extended with `is_active`, `deactivated_at`, encrypted MFA columns, `last_login_*`), password reset tokens, sessions (FK added), cache, jobs, permission tables (spatie), `media_assets`, `site_settings` + `social_links`, `pages` + `seo_metadata` + `navigation_menus` + `navigation_items`, `audit_logs`. ER diagram and retention rules: [DATABASE_ARCHITECTURE.md](docs/architecture/DATABASE_ARCHITECTURE.md). Verified `migrate` → `migrate:rollback` → `migrate` on PostgreSQL 18.

## 8. API endpoints

| Method | Path | Auth | Rate limit | Returns |
|---|---|---|---|---|
| GET | `/api/v1/health` | none | 120/min/IP | `{status: ok \| degraded}` (200 or 503), nothing else |
| GET | `/api/v1/site/settings` | none | 120/min/IP | Verified and public settings only; social links that are published |
| GET | `/api/v1/site/navigation` | none | 120/min/IP | Header and footer items linking to published pages or safe URLs |
| any | `/api/*` (unknown) | n/a | n/a | 404 error envelope |

## 9. Administration

Panel at `/admin`. Navigation groups: **Overview** (Dashboard) · **Website Management** (Pages, Navigation) · **Administration** (Administrators, Roles & permissions, Audit Logs) · **Settings** (Branding, Company Information, Contact Details, Legal Information, Social Links). Role matrix: [ACCESS_CONTROL.md](docs/security/ACCESS_CONTROL.md).

## 10. Screenshots (real captures, 14 Dec 2026)

Captured by `apps/web/scripts/capture-sprint1.mjs` against the local servers with `DevelopmentSeeder` data. The round "N" badge in public-site captures is the Next.js development-mode indicator; it does not appear in production builds.

| | |
|---|---|
| Desktop public preview: ![](docs/screenshots/01-public-desktop.png) | Mobile public preview: ![](docs/screenshots/02-public-mobile.png) |
| Mobile navigation: ![](docs/screenshots/02b-public-mobile-menu.png) | Admin login: ![](docs/screenshots/03-admin-login.png) |
| MFA setup (forced): ![](docs/screenshots/03b-admin-mfa-setup.png) | MFA challenge: ![](docs/screenshots/03c-admin-mfa-challenge.png) |
| Dashboard: ![](docs/screenshots/04-admin-dashboard.png) | Company settings: ![](docs/screenshots/05-admin-company-settings.png) |
| Roles: ![](docs/screenshots/05b-admin-roles.png) | Audit log: ![](docs/screenshots/05c-admin-audit-log.png) |
| Navigation management: ![](docs/screenshots/05d-admin-navigation.png) | Component showcase: ![](docs/screenshots/06-component-showcase.png) |

The QR code and TOTP secret in the MFA setup screenshot have been redacted (development account only).

## 11. Security

Implemented controls and accepted risks: [SECURITY_BASELINE.md](docs/security/SECURITY_BASELINE.md) and [THREAT_MODEL.md](docs/security/THREAT_MODEL.md). Issues **found and fixed during the sprint**:

1. **Filament closures received blank queries** (parameters named `$q`/`$r` instead of `$query`/`$record`). This broke the role-permission form, the user-role form and the audit date filter. All closures were renamed and regression tests added.
2. **Third-party avatar leak:** Filament's default avatar sends administrators' initials to ui-avatars.com. Replaced with a local SVG provider.
3. **Strict-mode crash** in the MFA middleware for freshly created users. Fixed with attribute defaults.
4. **Tabs contrast** of 3.97:1 (default shadcn) caught by axe. Restyled to 6.8:1 or better.
5. **Backend `robots.txt` allowed crawling.** Changed to `Disallow: /`.
6. MFA enrolment changes now produce dedicated `auth.mfa_enabled`/`auth.mfa_disabled` audit events.

Unresolved risks: R-1 public CSP `'unsafe-inline'`, R-2 admin CSP `'unsafe-eval'` (Alpine), R-3 `TRUSTED_PROXIES` must be set in production, R-4 no SES yet, R-5 no backups yet, R-6/R-7 local machine findings (Composer TLS off; PostgreSQL on `0.0.0.0`).

## 12. Testing

| Suite | Executed | Passed | Failed | Skipped |
|---|---|---|---|---|
| Backend Pest (PostgreSQL, `whizzonby_test`): unit + feature | 71 (269 assertions) | **71** | 0 | 0 |
| Frontend Vitest (components, SEO, IA) | 15 | **15** | 0 | 0 |
| Playwright E2E + axe (desktop Chromium 1440px and Pixel 7) | 42 | **31** | 0 | 11 ¹ |
| Contrast token check (28 pairs) | 28 | **28** | 0 | 0 |
| Pint (style) | ✔ | ✔ | | |
| Larastan level 5 | ✔ | 0 errors | | |
| TypeScript strict / ESLint | ✔ | ✔ | | |
| `composer audit` / `pnpm audit --prod` | ✔ | no advisories | | |
| Next.js production build (`SITE_ENV=production`) | ✔ | ✔ (showcase 404, robots disallow, empty sitemap, HSTS verified) | | |
| Real-browser MFA flow (setup + challenge) | ✔ | ✔ | | |

¹ Not disabled tests. They are **device-scoped**: the 8-width viewport sweep (320–1920 px) and the desktop mega-menu test run only in the desktop project (9 skips on mobile); the two mobile-menu tests run only on mobile (2 skips on desktop).

**Coverage of the §33 list:** admin authentication ✔ · invalid logins ✔ · role-based authorisation ✔ (every role × route) · protected routes ✔ · company settings management ✔ · public settings API ✔ · private-information exclusion ✔ (including a DB-tampering case) · navigation management ✔ · audit log creation ✔ · responsive navigation ✔ · keyboard accessibility ✔ (skip link, mega menu, mobile dialog focus return) · public rendering ✔.

**Accessibility:** axe (WCAG 2.0/2.1/2.2 A and AA tags) reports no violations on `/`, `/dev/components` and the 404 page in both projects. Keyboard checks are automated as above. *This is not proof of full WCAG 2.2 AA conformance.* A manual screen-reader pass (NVDA/VoiceOver) is still outstanding.

**Performance:** Lighthouse was **not run** in Sprint 1 (no complete public page exists, and the targets apply to "representative completed pages"). The homepage preview is prerendered static HTML with minimal client JS (only the navigation components are client components). Measure in Sprint 2 on the real homepage, with field Core Web Vitals after deployment.

## 13. Development instructions

```bash
# Native (verified), see docs/deployment/LOCAL_DEVELOPMENT.md for the database setup
cd apps/backend && composer install && cp .env.example .env   # set CACHE_STORE/QUEUE_CONNECTION=database if no Redis
php artisan key:generate && php artisan migrate --seed
php artisan whizzonby:create-admin
php artisan serve --host=127.0.0.1 --port=8000

cd apps/web && pnpm install
printf 'SITE_ENV=development\nSITE_URL=http://localhost:3000\nAPI_INTERNAL_URL=http://127.0.0.1:8000\n' > .env.local
pnpm dev

# Docker (reference)
./infrastructure/scripts/dev.sh setup && ./infrastructure/scripts/dev.sh admin

# Tests
cd apps/backend && php artisan test
cd apps/web && pnpm typecheck && pnpm lint && pnpm test && pnpm test:e2e
```

## 14. Known issues and limitations

1. **Docker Compose not executed on this machine.** The WSL engine fails to start. The compose file, Dockerfiles and init scripts were written and reviewed but not run. Fix Docker Desktop (Troubleshoot → Restart or Reset, `wsl --update`, reboot), then run `dev.sh setup` to validate. CI does not exercise Compose either.
2. **CI has not run on GitHub yet.** No remote exists and nothing is committed. The workflows were written from the commands that pass locally.
3. **Local run used database cache and queue drivers** (no Redis on this machine). Redis-specific behaviour (for example rate limiting under concurrency) is unverified locally.
4. **Local PostgreSQL is 18**, while Docker and CI use 17. The schema uses no version-specific features.
5. **Settings verification UX:** changing a value *and* keeping "Verified" ticked in the same save stores it as unverified (by design: re-verify after reviewing the new value). Needs a clearer message.
6. Page records are stored but **not rendered** publicly yet (Sprint 2).
7. Dev Super Administrator in the local database has MFA enabled from the verification run. Reset with `php artisan migrate:fresh --seed && php artisan db:seed --class=DevelopmentSeeder`.
8. A stray folder **`E:\whizzonby%20new\`** (containing only early screenshot copies) was created by a path-encoding bug in the capture script (since fixed). The safety guard blocked me from deleting it, so please delete it manually.

## 15. Deferred (by design)

Full homepage and service/industry pages, photography, contact/enquiry form, legal pages (need legal review), security.txt (Sprint 2) · Portfolio and case studies (Sprint 3) · Procurement centre, document uploads, signed downloads (Sprint 4) · CRM, newsletter, analytics with consent management, redirects module, media library UI (later sprints) · Authenticated API (Sanctum) when a consumer exists · Production infrastructure and deployment.

## 16. Sprint 2 readiness

**Ready**, with these inputs needed from the business:

1. **Verified company facts** to enter in the admin panel: legal name, Companies House number, registered office, contact email and phone, VAT and ICO numbers (if applicable), social profiles.
2. **Content decisions:** confirm the positioning and tagline; which current services (including the sport-analytics offerings on the live site) continue; approve the homepage copy.
3. **Photography:** approve the direction and sources (licences go in the asset register first).
4. **Legal:** who will review the privacy notice, cookie policy and terms.
5. **Repository:** confirm the GitHub remote, so the code can be committed and CI run for the first time.

Technical blockers: none for development. Docker Desktop needs repairing before the Docker workflow can be validated.
