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
| R-6 | Herd's Composer on the author's machine runs with TLS verification disabled | Lockfile hashes; CI uses a clean Composer | Owner to re-enable `secure-http`/TLS in the global Composer config |
| R-7 | Local PostgreSQL 18 on the author's machine listens on `0.0.0.0` | Dev-only credentials | Owner to set `listen_addresses = 'localhost'` |

Reporting a vulnerability: set **Settings → Company Information → Security contact email** (internal) and publish a `security.txt` once a verified contact exists (Sprint 2).
