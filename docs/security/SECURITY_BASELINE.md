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

## Controls added in Sprint 4 (procurement)

| Area | Control | Evidence |
|---|---|---|
| Document storage | Private disks (`procurement_documents`, `procurement_evidence`) with no web route; UUID file names; original names kept as labels only | `config/filesystems.php`, `DocumentStorage` |
| Upload validation | PDF only, decided from the bytes (finfo, `%PDF-` header, `%%EOF`); 20 MB limit; encrypted PDFs refused; active content (JavaScript, Launch, EmbeddedFile, RichMedia, XFA, including hex-escaped names) refused; auto-run actions flagged | `DocumentStorage::inspect`, DocumentLibraryTest |
| Malware handling | **No scanner available: this is not malware scanning.** Every upload is quarantined until a person with `procurement.documents.security_review` records a review; approval is impossible before that | `DocumentWorkflow::approvalBlockers` |
| Immutability | Version files, checksums and identity can never change; details freeze at submission; approvals append-only with the SHA-256 | `DocumentVersion` hooks, tests |
| Restricted delivery | 64-character random tokens (~381 bits), SHA-256 hashed at rest, bound to one request and one version; expiry; download limit (row-locked counter); revocation on request revocation, withdrawal, expiry, archive or supersession; uniform 404 for any failure | `AccessGrant`, `AccessService`, DocumentRequestTest |
| Bearer limitation | Links are bearer credentials. Optional one-time email code (HMAC-hashed, 10 min, 5 attempts, 5 codes per link) opens a 30-minute session held in an HttpOnly, SameSite=Strict cookie scoped to the link's path | `AccessService`, `actions.ts` |
| Token confidentiality | Tokens are redeemable only server-to-server (internal token); never logged or audited (grant IDs are); `Referrer-Policy: no-referrer`, `no-store`, `noindex, noarchive` on access pages, downloads and API responses; robots Disallow | `proxy.ts`, `next.config.ts`, `ProcurementController` |
| Real status codes | Invalid preview and access tokens are rejected in `proxy.ts` before rendering starts, so the response is a real 404 (Sprint 3 known issue resolved) | E2E and HEAD tests |
| PDF generation isolation | Dompdf with remote resources, JavaScript and PHP disabled; local file access chrooted to `resources/pdf` (approved fonts and logo); input is a data snapshot rendered by an escaping Blade template, never user HTML, URLs or paths | `PdfRenderer` |
| Public API | Explicit field allowlists in `PublicProcurement`; no opportunities, private identifiers, policy numbers, evidence, admin identities, storage paths, tokens or unapproved documents | SupplierProfileTest, DocumentLibraryTest |
| Header hardening | `SecurityHeaders` no longer weakens a stricter `Referrer-Policy`, CSP or `X-Robots-Tag` set by a controller (bug found by tests in Sprint 4) | `SecurityHeaders` |
| Rate limiting | Document requests (5/hour, 20/day per visitor hash); access-link redemption (20/min); procurement enquiries share the enquiry limits | `AppServiceProvider` |
| Queued email | Idempotent (ledger keyed per message), encrypted job payloads (`ShouldBeEncrypted`), access emails re-check the grant before sending; documents never attached | `SendProcurementEmail` |
| Timezones | Deadline instants stored in UTC (database session pinned to UTC; models convert before saving) | `StoresInstantsInAppTimezone`, OpportunityTest |
| Fixtures | `procurement:fixtures` refuses to run in production; fixture records are flagged and excluded from production public queries | `ProcurementFixtures` |

### Accepted risks and follow-ups (Sprint 4)

- **No malware scanner.** Mitigated by quarantine plus manual review; recommend ClamAV (or a managed scanner) in production (Sprint 7/8).
- **Bearer links.** Documented; email verification available per document. Not proof of identity.
- **Cold-start proxy bypass.** In the standalone production build, the very first request a fresh Next.js process serves was observed to skip `proxy.ts` (an invalid token then returns the not-found page with HTTP 200; no data is exposed: the page validates again and is `noindex`, `no-store`). Every subsequent request is gated. Mitigation: a warm-up/health request on start (Sprint 8 deployment). Re-test on Next.js upgrades.
- **Local log mailer** writes full email bodies, including access links, to `storage/logs` in development. Never use the log mailer in a shared environment.
- **Four-eyes approval** (approver ≠ uploader) is not enforced; owner decision pending.

## Controls added in Sprint 5 (CRM and commercial)

- **File scanning interface (ADR-039).** `FILE_SCANNER=none|clamd|clamscan`. With `none` (the default, and the state of this environment), uploads stay quarantined until a person records a security review. That review and the PDF structure checks are **not malware scanning**. Infected files are rejected and not stored.
  - **Production release blocker:** install ClamAV (`clamd` with up-to-date signatures via `freshclam`) on the production host or a sidecar, set `FILE_SCANNER=clamd` and `CLAMD_ADDRESS`, then verify with the EICAR test file: the upload must be rejected and the audit log must show the engine result. Re-run after every signature-update failure alert.
- **Four-eyes approval** is configurable per domain and off by default; self-approval is recorded in the approval note, never silent (ADR-040).
- **Commercial files** use a private disk, UUID names, SHA-256 checksums, PDF-only uploads (decided from the bytes, 20 MB limit) and permission-checked, audited downloads through `AdminCommercialFileController` (`no-store`, `nosniff`, attachment disposition).
- **PDF generation** reuses the isolated Dompdf renderer (ADR-031). Company facts come only from verified settings; draft previews are watermarked.
- **Emails to contacts** are never sent automatically. Sending needs `crm.communications.send` and is blocked for do-not-contact, suppressed or non-consenting recipients. Bodies are plain text. In development the `log` mailer delivers nothing.
- **CSV exports** prefix cells starting with `=`, `+`, `-`, `@`, tab or CR with an apostrophe.
- **Audit:** create, update, transition, approval, export, download, merge, privacy and policy changes are audited. Contact personal fields are redacted from audit diffs.
- **Money:** decimal arithmetic only (ADR-044).

Accepted risks for Sprint 5: no malware scanner (above); global search without trigram indexes (performance, not security); a first-hit soft 404 on unknown public URLs (status 200 with `noindex`, ADR-038).

## Sprint 6 additions

- **Analytics**: first-party only; allowlisted events; no cookies, IPs, user agents or identifiers; relay checks origin and uses the internal token; raw events pruned after 30 days.
- **Consent**: nothing optional runs before opt-in; versioned record; attribution cleared on withdrawal.
- **Newsletter**: double opt-in; neutral responses (no enumeration); throttled subscribe and token endpoints; token hashes; one-click unsubscribe; hashed suppression shared with the CRM and kept after erasure.
- **Email**: live sending off by default; test sends to configured internal addresses only; header-injection stripping; internal CTAs only; no tracking pixels; SNS webhook signature, certificate host, topic allowlist, replay window and event dedupe.
- **Content**: article HTML sanitised to an inline allowlist; drafts never reach the API; redirects internal only and validated; generated images render only published titles.
- **Fixtures**: `procurement:fixtures --remove` and `crm:fixtures --remove` now restore a setting only if it still holds the fixture value, so real company details entered later can't be deleted.
- **Malware scanning**: still a **production release blocker**. The ClamAV client is now tested over a real socket against a protocol-level stand-in (clean, EICAR including across chunk boundaries, timeout, error, quarantine, rejection, authorised release); a real ClamAV daemon has not been available here (`CLAMD_TEST_ADDRESS` test skipped).
