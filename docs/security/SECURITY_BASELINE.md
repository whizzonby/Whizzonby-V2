# Security Baseline

> These controls are engineering foundations. They **do not** amount to formal certification or regulatory compliance (e.g. Cyber Essentials, ISO 27001, UK GDPR conformity). No such claim may be made on the basis of this document.

## Controls implemented in Sprint 1

| Area | Control | Where | Verified by |
|---|---|---|---|
| Authentication | bcrypt (12 rounds), password policy ≥ 12 chars, mixed case, numbers and symbols; breached-password check (HIBP k-anonymity) in production | `AppServiceProvider`, `Password::defaults()` | `ManagementTest` (weak password rejected), `AuthenticationTest` (hashing) |
| Authentication | Login rate limit, 5 attempts per minute | Filament `Login` | `AuthenticationTest` |
| Authentication | **Mandatory TOTP MFA** with recovery codes; MFA challenge rate limited; secrets encrypted at rest | `AdminPanelProvider`, `User` casts | Feature tests plus real-browser verification (`apps/web/scripts/capture-sprint1.mjs`) |
| Authentication | No public registration. First admin via `php artisan whizzonby:create-admin` (passwords never accepted as CLI arguments) | `CreateAdministrator` | `ManagementTest` |
| Sessions | DB sessions, encrypted, `HttpOnly`, `SameSite=Lax`, `Secure` in HTTPS environments, 60-minute idle lifetime, expire on browser close, regenerated on login | `.env.example`, Laravel | config review |
| Sessions | Deactivation deletes all of the user's sessions and remember token; `EnsureAdminIsActive` signs out on the next request | `UserResource::setActive`, middleware | `ManagementTest`, `AuthenticationTest` |
| Authorisation | Server-side policies for every resource; permission per feature; no `Gate::before` bypass | `app/Modules/*/Policies` | `AuthorisationTest` (every role × every route) |
| Authorisation | Privilege-escalation guards: nobody changes their own roles; Administrators can't grant Administrator or Super Administrator, or edit Super Administrators; post-save role re-check inside a DB transaction | `UserPolicy`, `CreateUser`, `EditUser` | `AuthorisationTest` |
| Authorisation | Model-level guards: publishing pages needs `pages.publish`; verifying or publishing settings needs `settings.verify` | `Page`, `SiteSetting`, `SocialLink` `saving` hooks | `AuthorisationTest`, `ManagementTest` |
| CSRF | Laravel `PreventRequestForgery` on all panel routes | Filament middleware | framework |
| XSS | Blade and React escaping; JSON-LD escaped (`<` → `<`); rich-text editor limited toolbar; no user HTML rendered publicly in Sprint 1 | `lib/seo.ts` | Vitest |
| Injection | Eloquent and query builder only (parameterised); no raw SQL with input | codebase | Larastan, review |
| Input validation | Filament form rules (slug regex and reserved list, `https://` URLs, email, lengths); safe navigation URLs only (`/…` or `https://`; blocks `javascript:`, `data:`, `//`) | resources, `NavigationItem::isSafeUrl` | `NavigationUrlSafetyTest`, `ManagementTest` |
| Public data exposure | Allowlist in code (`SettingsRegistry`) **and** DB flags (`is_public` + `is_verified`); explicit API resources; no model serialisation | `PublicSettings`, `PublicSettingsResource` | `PublicApiTest` |
| HTTP headers (API and admin) | `X-Content-Type-Options`, `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`, COOP, HSTS on HTTPS, CSP (API `default-src 'none'`); admin `noindex` and `no-store`; `X-Powered-By` removed | `SecurityHeaders` | `PublicApiTest`, `AuthenticationTest` |
| HTTP headers (public site) | CSP, nosniff, frame DENY, Referrer-Policy, Permissions-Policy, COOP, HSTS (production), `X-Robots-Tag` outside indexable production; `poweredByHeader: false` | `next.config.ts` | Playwright |
| Rate limiting | Public API 120 requests/minute per IP (configurable) | `AppServiceProvider` | `PublicApiTest` |
| Error handling | API never returns traces or exception messages (consistent envelope with `request_id`); Next.js error pages show only a digest | `bootstrap/app.php`, `app/(site)/error.tsx` | `PublicApiTest` |
| Health endpoint | Returns only `ok` or `degraded`; no versions, hosts or dependency names | `HealthController` | `PublicApiTest` |
| Audit | Append-only (`updating`/`deleting` throw); redaction of secrets; request ID; login success, failure (email hashed), logout, lockout, password reset, MFA enabled/disabled/reset, role and permission changes, and every admin create, update or delete | `Modules/Audit` | tests |
| Storage | S3 disk defaults to `private`; MinIO bucket created with anonymous access `none`; private media only through short-lived signed URLs after authorisation | `config/filesystems.php`, `docker-compose.yml`, `MediaAsset::temporaryUrl()` | config review |
| Secrets | `.env` git-ignored; documented `.env.example` files contain only local-only placeholders; gitleaks in CI with a narrow allowlist; no secrets in frontend bundles (no `NEXT_PUBLIC_` variables; `server-only` modules) | `.gitignore`, `.gitleaks.toml`, `lib/env.ts` | CI |
| Dependencies | `composer audit` and `pnpm audit --prod` in CI (weekly too); Dependabot | `.github/` | Clean on 14 Dec 2026 |
| Privacy | No analytics or tracking. Admin avatars generated locally (Filament's default avatar sends initials to ui-avatars.com; removed). The admin panel made **zero** third-party requests in testing. | `LocalAvatarProvider` | capture script |
| Indexing | Dev and staging: robots `Disallow: /`, meta `noindex`, `X-Robots-Tag`. Backend origin `Disallow: /`. | `robots.ts`, `public/robots.txt` | Playwright |

## Accepted risks and follow-ups

| ID | Risk | Mitigation now | Follow-up |
|---|---|---|---|
| R-1 | Public-site CSP allows `'unsafe-inline'` scripts (Next.js inline bootstrap; nonces would force dynamic rendering) | No third-party script origins; no user-generated HTML; JSON-LD escaped; `object-src 'none'`, `base-uri 'self'`, `frame-ancestors 'none'` | Evaluate hash-based CSP / SRI when Next.js support is stable, or nonces for dynamic routes (Sprint 2–3) |
| R-2 | Admin CSP allows `'unsafe-eval'` (Alpine.js expressions in Livewire/Filament) | Admin is authenticated, MFA-protected, `frame-ancestors 'none'` | Track Filament's CSP-safe Alpine build |
| R-3 | `TRUSTED_PROXIES` misconfiguration would let clients spoof IPs in audit logs and rate limits | Defaults to `127.0.0.1` | Set to the load-balancer CIDR in production |
| R-4 | Password reset emails need real mail delivery | Mail goes to Mailpit/log in dev | Configure Amazon SES (SPF/DKIM/DMARC) before production |
| R-5 | No automated backup or restore yet | n/a (no production) | RDS/pg_dump backups plus a restore drill before go-live |
| R-6 | ~~Herd's Composer ran with TLS verification disabled~~ | **Resolved in Sprint 2:** insecure keys removed (backup kept), Composer 2.11.4 | — |
| R-7 | Local PostgreSQL 18 listens on all interfaces and `pg_hba.conf` uses `trust` for local connections | Windows Firewall blocks inbound 5432 | **Owner (admin rights):** step-by-step procedure with backups, role passwords, rollback: [../deployment/POSTGRESQL_HARDENING.md](../deployment/POSTGRESQL_HARDENING.md). Other projects' databases share this server, so it is not applied automatically. |
| R-8 | Enquiry endpoint abuse (spam, mail bombing) | Honeypot, minimum fill time, hourly and daily per-IP limits, duplicate suppression, acknowledgement only to the submitter's own address, queued mail | Add CAPTCHA/Turnstile only if spam is observed (would need a privacy review) |
| R-9 | `X-Client-IP` spoofing | Trusted only with a valid `X-Internal-Token` (constant-time compare); otherwise the TCP peer is used | Rotate `INTERNAL_API_TOKEN` with other secrets |
| R-10 | Public CSP still `'unsafe-inline'` (R-1 re-reviewed in Sprint 2) | Unchanged reasoning: no third-party scripts; CMS HTML sanitised server-side; JSON-LD escaped | Revisit with nonces when pages become dynamic |

## Controls added in Sprint 2

| Area | Control | Where | Verified by |
|---|---|---|---|
| Enquiries: anti-abuse | Honeypot (`website`), minimum elapsed time (3 s), rate limits per IP (hourly/daily, configurable), duplicate fingerprint within 10 minutes (returns the original reference, sends no new mail) | `StoreEnquiryRequest`, `EnquiryService`, `AppServiceProvider` | `EnquiryApiTest` |
| Enquiries: data minimisation | No raw IP stored: keyed HMAC `ip_hash`, deleted after 30 days; retention pruning (`enquiries:prune`, scheduled); PII excluded from audit diffs; privacy-notice version recorded per enquiry; admin "Erase" for data-subject requests | `Enquiry`, `PruneEnquiries` | `EnquiryApiTest`, `Sprint2AdminTest` |
| Enquiries: email safety | Plain-text and HTML mail with escaped user content; no user-supplied headers; team notification only to a **verified** settings address; idempotent queued jobs (`ShouldBeUnique`, sent-at markers) | `Mail/*`, `Jobs/*` | tests and a real local submission |
| Trusted client IP | `X-Client-IP` honoured only with a valid `X-Internal-Token` from the Next.js server | `ResolveClientIp` | `EnquiryApiTest` |
| CMS content | Typed section schema with validation; rich text sanitised with symfony/html-sanitizer (allowlist of tags; links limited to `https:`, `mailto:`, relative) on save | `ContentSections`, `HtmlSanitizer` | `ContentApiTest`, `Sprint2AdminTest` |
| Legal pages | Can't be published without an approved legal review, reviewer and date (model guard) | `Page` | `Sprint2AdminTest` |
| Media uploads | Type checked by content, not extension (JPEG/PNG/WebP only); size and pixel limits; **re-encoded with GD** (strips metadata and polyglot payloads); random UUID names; private disk; served only when public, via `/media/{uuid}.{ext}` with `nosniff` and a restrictive CSP | `MediaUploader`, `MediaController` | `Sprint2AdminTest` |
| Revalidation webhook | Shared secret compared in constant time; tag allowlist; no-op when unset | `app/api/revalidate/route.ts` | Vitest, manual |
| Settings | Changing a value clears verification and records `verification_reset_at`; a value can't be verified in the same save that changes it | `SiteSetting` | `ManagementTest` |
| Disclosure | `/.well-known/security.txt` published **only** when a verified, public security contact exists (fails closed; 404 now) | `security.txt/route.ts`, `ContentController` | Vitest, E2E |
| Toolchain | Composer TLS verification restored (R-6) | global Composer config | `composer diagnose` |

Reporting a vulnerability: `security.txt` appears automatically once **Settings → Contact Details → Security contact email** is verified and made public.

## Controls added in Sprint 3

| Area | Control | Where | Verified by |
|---|---|---|---|
| Publication workflow | Status only via `PublicationWorkflow` (transaction + row lock); workflow columns not mass assignable; new records forced to Draft; each step permission-checked | `PublicationWorkflow`, `HasPublicationWorkflow` | `PortfolioWorkflowTest` |
| Approval integrity | Claims fingerprinted at approval; any change resets to Draft (fields, relationships, media); public reads re-check the fingerprint (defeats direct SQL edits) | `HasPublicationWorkflow`, `PublicPortfolio` | `PortfolioWorkflowTest` (bypass test) |
| Approval conditions | Verified evidence, publish permission, a technology, verification record; client named only with permission; adaptations need attribution; no fixture media | `Project::approvalBlockers()` | `PortfolioWorkflowTest` |
| Private evidence | Separate permission; private `evidence` disk; download only through an authorised admin action; references redacted from audit | `ProjectEvidence`, `EvidenceRelationManager` | `PortfolioAdminTest` |
| API field allowlisting | `PortfolioPresenter` builds every public array explicitly; no internal fields, reviewer identities, paths or evidence | `PortfolioPresenter` | `PublicPortfolioApiTest` |
| Unpublished exclusion | One snapshot feeds lists, detail, search, facets, related content, sitemap, navigation and media; cache invalidated on every change | `PublicPortfolio` | `PublicPortfolioApiTest` |
| Media | Project images private until permitted **and** project visible; fixtures never public; admin thumbnails via an authenticated route | `MediaController`, `AdminMediaPreviewController` | tests |
| SVG diagrams | Allowlist sanitiser (no XXE, scripts, handlers, external refs); sandbox CSP; `<img>` rendering | `SvgSanitizer` | `PortfolioAdminTest` |
| Draft previews | Hashed 256-bit tokens, 30 min, record-bound, internal-token-only API, deactivation revokes; `noindex`, `no-store`, `no-referrer`, robots Disallow, no OG metadata; preview images bypass the optimiser cache | `PreviewToken`, `/preview/[token]`, `next.config.ts` | `PublicPortfolioApiTest` |
| External URLs | `https` only, no credentials or IP hosts, store links pinned to apps.apple.com / play.google.com; only verified links shown | `ExternalUrl`, `Product` | `PublicPortfolioApiTest` |
| Rich text | Overviews, challenges, solutions, industry text sanitised on save (allowlist) | `HtmlSanitizer` | `PortfolioAdminTest` |
| Enquiry context | Slugs only; unpublished or unknown references dropped server-side | `StoreEnquiryRequest`, `EnquiryService` | `PublicPortfolioApiTest` |
| Robustness | Frontend revalidation failure never blocks an admin save | `RevalidateFrontend` | `PortfolioAdminTest` |
