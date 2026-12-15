# Sprint 2 Implementation Report

**Scope:** premium corporate website, enquiry workflow, services and CMS rendering, media and legal foundations, plus the Sprint 1 remediation items.
**Dates:** 14–15 December 2026. **Environment:** local only (Windows 10, Herd PHP 8.3, native PostgreSQL 18, Node 24). **Nothing was deployed, and the live whizzonby.com was not touched.**

**Status key:** ✅ implemented and verified · 🟡 implemented, not fully verified · 🟠 partial · ⏭ deferred · ⛔ blocked (needs owner action)

---

## 1. Executive summary

The working corporate website is built: the homepage, About, Services, seven service pages, Our Approach, Partnerships and Contact, with an enquiry form that works end to end (form → API → database → queued emails → admin). Services, CMS pages, navigation and media are managed in Filament. The legal notices exist as drafts that the system **won't let anyone publish** until a legal review is recorded.

| Area | Result |
|---|---|
| Backend tests | ✅ 129/129 Pest (514 assertions); Larastan level 5: 0 errors; Pint clean |
| Frontend tests | ✅ Vitest 28/28; Playwright 85 passed, 0 failed (13 skipped by design: device-specific tests run once on the other device project); typecheck and lint clean |
| Accessibility | ✅ axe (WCAG 2.2 A/AA rules): 0 violations on every public page, both projects; Lighthouse Accessibility 100 on all 10 runs. 🟡 Manual screen-reader test **not done** |
| Lighthouse (lab) | Desktop: 99–100 performance, 100 elsewhere. Mobile: performance 89–92; **LCP 3.3–3.7 s misses the 2.5 s target** under simulated slow 4G (see §16) |
| No fabricated facts | ✅ No clients, statistics, certifications, testimonials, offices or partnerships are published. Company facts remain unverified and unpublished. |
| Production | ✅ Production build succeeds. Not deployed. |
| Owner actions | ⛔ PostgreSQL authentication hardening and Docker (virtualisation) need administrator rights on this machine |

The Sprint 2 work is **not committed**. Only the Sprint 1 baseline (`898b496`) was authorised. The working tree is ready for a commit when you approve one.

## 2. Sprint 1 remediation results (§3)

| Item | Status | Detail |
|---|---|---|
| 3.1 Composer security | ✅ | The global config had `cafile: "NUL"`, `disable-tls: true` and `secure-http: false`. The insecure keys were removed (backup: `%APPDATA%\Composer\config.json.bak-2026-12-14-insecure`), and Composer was updated from 2.9.3 to **2.11.4** with TLS verification on. |
| 3.2 PostgreSQL | ⛔ diagnosed | PostgreSQL listens on all interfaces and `pg_hba.conf` uses **`trust`** for local connections. Windows Firewall blocks inbound 5432, so there is no network exposure. The fix needs admin rights: set `listen_addresses = 'localhost'`, change `pg_hba.conf` to `scram-sha-256`, and restart the service. Not changed, to avoid locking out your existing databases without your approval. |
| 3.3 Version control | ✅ | Sprint 1 baseline committed locally (`898b496`, no remote). `.env*`, dumps, generated Filament assets and logs are git-ignored. The MFA screenshot was redacted. The hard-coded dev password was removed (`DEV_SEED_PASSWORD`, or one is generated). Gitleaks allowlist reviewed. |
| 3.4 Docker and Redis | ⛔ diagnosed | Docker Desktop can't start because the Windows **Virtual Machine Platform / hypervisor isn't active**, although firmware virtualisation is on. Fix: run `wsl.exe --install --no-distribution` in an elevated terminal, then reboot. No reset or deletion was done. Development continued natively (database cache and queue drivers; no Redis, Mailpit or MinIO locally), so the Compose stack is **unvalidated** this sprint. |
| 3.5 Settings re-verification UX | ✅ | Editing a value clears verification and records `verification_reset_at`. A status hint appears per field (e.g. "Unverified: not published", "Changed: needs re-verification before it can be published", "Verified: not shown publicly"). A warning callout and notification explain that the value needs review before publication. A value can't be verified in the same save that changes it. `settings.verify` remains a separate permission. Covered by regression tests. |

## 3. Architecture changes

- New **Enquiries** module (`app/Modules/Enquiries`): models, enums, service, queued mail jobs, policies and the prune command.
- **Content** module extended: `Service`, typed page sections (`ContentSections`), `HtmlSanitizer`, `MediaUploader`, `PublicContent` (cached read models with a version key), and the `RevalidateFrontend` job.
- **Trusted client IP:** Next.js forwards `X-Client-IP` with `X-Internal-Token`; the `ResolveClientIp` middleware accepts it only with a valid token.
- **Media** is served from a private disk via `/media/{uuid}.{ext}` (Laravel), proxied by a Next.js rewrite locally and an Nginx location in production (reference config updated).
- **Cache invalidation:** content version bump, plus an optional Next.js `/api/revalidate` webhook (tag allowlist, constant-time secret check).
- **Images:** `sharp` added explicitly and its native libraries traced into the standalone build. Before this, the standalone server **silently served unoptimised JPEGs** (found during Lighthouse testing).
- Decisions recorded as ADR-015 to ADR-020 in `docs/architecture/ARCHITECTURE_DECISIONS.md`.

## 4. Design research findings

Seven reference sites were reviewed (`docs/design/DESIGN_RESEARCH.md`). **Limitations:** bjss.com now redirects to CGI UK, and kinandcarta.com to Valtech, so neither brand's own site could be analysed (the successors were used as proxies for navigation and footer only). Principles adopted: one idea per section, numbered directory rows instead of card grids, a process timeline, an editorial hero, a services mega menu with descriptions, the footer as a sitemap, and proof through clarity rather than logos or metrics (none are verified). Nothing was copied.

## 5. Brand identity decisions

- The existing logo is used **unchanged**. A favicon and Apple touch icon were cropped from the violet "W" mark (not redrawn).
- Navy remains the primary palette. **Restrained violet accents** now echo the mark: `#7C4DFF` for decorative rules and markers only; `#5B2EE0` for small accent text (7.21:1 on white); `#B9A2FF` on navy (7.24:1). Violet is never used for buttons or surfaces. All pairs are checked in CI by `check-contrast`.
- Typography is unchanged (Manrope and Inter, self-hosted).
- Recommendation carried over: supply an SVG master of the logo (the PNGs are soft on high-density screens).

## 6. Homepage implementation ✅

Sections follow spec §12: hero (headline, "Discuss Your Project" and "Explore Our Capabilities", photograph) · corporate introduction · core capabilities (7 numbered rows) · industries as **target audiences** ("designed for", not track record) · delivery methodology timeline · security and engineering quality · procurement and partnerships · final conversion band · footer. WebSite and Organization JSON-LD contain only verified fields.

⏭ **Omitted on purpose:** §4 "Engineering experience" (there are no verified projects, so showing placeholder projects would be fabrication; Sprint 3) and §9 "Insights" (no approved articles; Sprint 5).

## 7. Completed public pages

| Page | Status | Notes |
|---|---|---|
| `/` Home | ✅ | See §6 |
| `/about` | ✅ | Values framed as *commitments*, not achievements; no history, team or numbers (unverified) |
| `/services` | ✅ | Directory of 7 services from the CMS |
| `/services/{slug}` × 7 | ✅ | CMS-managed; three layout variants; challenges, capabilities, deliverables, technologies, engagement models, FAQs, related services; Service and FAQPage JSON-LD; per-service CTA |
| `/our-approach` | ✅ | Six stages, principles, engagement models; no promised SLAs |
| `/partnerships` | ✅ | Partnership types as invitations, not claimed partnerships |
| `/contact` | ✅ | Enquiry form; contact details appear only once verified (none yet) |
| `/{slug}` CMS pages | ✅ | Renders published pages with typed sections; drafts return 404 |
| `/privacy`, `/cookies`, `/terms`, `/accessibility` | 🟠 | Drafts seeded and **blocked from publication** until legal review (by design; see `docs/content/LEGAL_REVIEW_CHECKLIST.md`) |
| `/.well-known/security.txt` | ✅ | Returns 404 until a verified, public security contact exists (fails closed) |
| `/industries/*` | ⏭ | Moved to Sprint 3. Sector pages need sector evidence that doesn't exist yet. |

Navigation contains only live routes. The link-crawl E2E test found **no broken internal links**.

## 8. Photography and licensing ✅

13 real photographs from Unsplash (Unsplash License). Each was checked on its photo page (licence, and not AI-generated) and reviewed visually; one candidate was rejected. The photos are self-hosted, resized and served as AVIF/WebP by `next/image`. All are recorded in `docs/design/ASSET_REGISTER.md` with creator, URL and alt text. No image is presented as Whizzonby staff, offices or clients. Two copies were also imported through the media library, to prove the upload pipeline, with full licence metadata.

## 9. Database changes

Four new migrations. `migrate:fresh`, then `rollback --step=4`, then `migrate` all ran cleanly on the test database (15 Dec):
- `site_settings.verification_reset_at`.
- `services` and `service_related` (jsonb lists); `navigation_items.service_id` (restrictOnDelete) and `style`.
- `pages`: type, introduction, jsonb `sections`, featured image, legal review fields.
- `enquiries` and `enquiry_notes`.

No raw IP addresses are stored, only an HMAC `ip_hash`, nulled after 30 days. Details: `docs/architecture/DATABASE_ARCHITECTURE.md`.

The jsonb columns replaced json when PostgreSQL rejected `DISTINCT` on json in Filament relationship selects. The migrations were unreleased, so they were edited in place.

## 10. API endpoints

New in `/api/v1` (OpenAPI updated to 1.1.0):
- `GET /services` and `GET /services/{slug}`
- `GET /pages/{slug}`
- `GET /site/sitemap`
- `GET /site/security-contact`
- `POST /enquiries`

All responses use the standard envelope with `request_id`. Reads are rate limited and cacheable. `POST /enquiries` has its own hourly and daily limits and returns the same shape for new, duplicate and spam submissions.

## 11. Administration improvements ✅

- **Business Development** group: Enquiries (tabs by status, filters, view with status / assign / erase, history, append-only internal notes) and three dashboard widgets (stats, by service, recent).
- **Website Management:** Services (structured editor, related services, SEO), Pages (typed section builder, legal review fields), Navigation (link to service or page; button style) and Media library (upload with licence metadata).
- **Settings:** status badges per field and reset explanations (§2, item 3.5).
- **Permissions:** 7 new permissions (services, media, enquiries). Enquiries (personal data) go only to Business Development and Procurement Managers, Administrators and Super Administrators. Matrix: `docs/security/ACCESS_CONTROL.md`.

## 12. Enquiry workflow ✅

Visitor form (server action; works without JavaScript) → validation in Next.js and Laravel → anti-spam:
- honeypot field
- 3-second minimum fill time
- per-IP limits (5 per hour, 20 per day by default)
- duplicate suppression within 10 minutes

The enquiry is then stored with reference `WZ-XXXXXXXX`, status `new` and the privacy-notice version. Two emails are queued, and the visitor sees a confirmation with the reference (focus moves to it). Staff triage in the admin; every change is audited. Personal data is erasable, and retention is automatic (`enquiries:prune`, daily at 03:00).

Verified through the real browser form (e.g. `WZ-A9ZH8KZV`, `WZ-FNYQPQSL`), E2E tests, 19 API feature tests (validation, spam, rate limits, duplicates, IP trust, emails, pruning) and admin feature tests (permissions, status, assignment, notes, erasure).

## 13. Email notification results ✅ (local) / 🟡 (real delivery)

- **12 emails sent through the `log` mailer**: 6 visitor acknowledgements and 6 team notifications, all to reserved `example.test` addresses. **No email was sent to a real third party.**
- 0 failed jobs; 0 pending jobs.
- Plain-text and HTML versions, user content escaped. The acknowledgement goes only to the submitter's own address and promises no response time.
- The team notification is sent only once the recipient setting is **verified**. This was tested: it was held until `dev-team@example.test` was verified, then sent.
- Jobs are idempotent (sent-at markers, `ShouldBeUnique`), with 5 tries and backoff of 1 min, 5 min, 15 min and 1 h. Permanent failure is logged without personal data. The two `testing.ERROR` lines in the dev log come from the test that exercises this path.
- 🟡 **Not verified:** real delivery through Amazon SES, and SPF/DKIM/DMARC. This needs production mail setup and your approval.

## 14. SEO implementation ✅

- Per-page titles, descriptions, canonical URLs, Open Graph and Twitter cards.
- JSON-LD: WebSite, Organization (verified fields only), BreadcrumbList, Service, FAQPage.
- `sitemap.xml` lists the 13 live coded routes plus published CMS pages; `robots.txt` is environment-aware. Development and staging are `noindex` (meta, header and robots).
- One H1 per page and a logical heading order (tested).
- Lighthouse SEO is 100 on all 10 runs.
- Legacy redirects are **prepared, not active** (`docs/deployment/LEGACY_REDIRECT_MAP.md`; five rows need your confirmation).

## 15. Accessibility results

| Check | Result |
|---|---|
| axe-core (WCAG 2.2 A/AA rule set), every public page plus 404 plus the contact form error state, desktop and mobile projects | ✅ 0 violations |
| Keyboard: skip link, mega menu with the keyboard, mobile menu dialog (focus trap, Escape returns focus), visible focus | ✅ E2E tests |
| Form: labels, error summary that takes focus with links to fields, `aria-describedby`, confirmation focus | ✅ E2E and unit tests |
| Target size: error-summary links were enlarged after axe flagged them | ✅ fixed |
| Colour contrast (CI script, including the new violet pairs) | ✅ all pairs pass |
| Reflow: no horizontal scroll at 320, 375, 390, 768, 1024, 1280, 1440 and 1920 px | ✅ E2E (one 320 px overflow from a non-wrapping button was found and fixed) |
| Reduced motion | ✅ animations respect `prefers-reduced-motion` |
| **Manual screen-reader testing (NVDA / VoiceOver)** | 🟡 **Not performed.** No screen reader was available in this environment. It's on the legal checklist, and the accessibility statement must not be published until it's done. |

Automated tools catch only part of WCAG. These results aren't a conformance claim.

## 16. Lighthouse results (laboratory)

**Conditions:** Lighthouse 12, headless Chromium 1259, local production build (`next build`, standalone server) on `localhost:3100`, with the API on the same machine. Mobile preset: simulated throttling, 150 ms RTT, ~1.6 Mbps, 4× CPU slowdown. Desktop preset: Lighthouse's desktop defaults. **3 runs per page; the median is reported.** These are lab measurements on a developer laptop, **not field data**. INP can only be measured in the field (no real-user monitoring exists yet).

| Page | Mobile perf | Mobile LCP | Mobile CLS / TBT | Desktop perf | Desktop LCP | A11y / BP / SEO (all runs) |
|---|---|---|---|---|---|---|
| Home | 90 | 3.6 s | 0 / 106 ms | 100 | 0.7 s | 100 / 100 / 100 |
| About | 92 | 3.3 s | 0 / 30 ms | 100 | 0.7 s | 100 / 100 / 100 |
| Services | 91 | 3.5 s | 0 / 22 ms | 100 | 0.6 s | 100 / 100 / 100 |
| Cloud & DevOps | 89 (runs 82, 89, 89) | 3.7 s | 0 / 80 ms | 100 | 0.8 s | 100 / 100 / 100 |
| Contact | 92 | 3.3 s | 0 / 44 ms | 100 | 0.7 s | 100 / 100 / 100 |

**Against targets:**
- ✅ Accessibility 95+, SEO 95+ and CLS ≤ 0.1 are met everywhere.
- ✅ Desktop performance and LCP are met.
- 🟠 Mobile performance is 89–92 (the service page median is 1 point short).
- ❌ **Mobile LCP (3.3–3.7 s) misses the 2.5 s target.**

**Optimisations made during testing:**
- Fixed the missing `sharp` libraries: hero images went from ~116 KB JPEG to ~5–30 KB AVIF.
- Hero images get `preload` and `fetchPriority="high"`.
- The logo no longer competes with the hero for a preload.
- Added a favicon (it had been a 404 console error, which cost Best Practices points).

**Remaining LCP time** is image load under simulated 1.6 Mbps plus render delay from hydration on a 4× slowed CPU. Next steps: serve images from the CDN edge (CloudFront in production removes the local-server round trip), consider a smaller mobile hero crop, and measure real-user LCP/INP after launch. No content was removed to raise scores.

Reports: `docs/screenshots/sprint-2/lighthouse/` (10 HTML reports, 4 score screenshots, `summary.json`).

## 17. Security improvements

Full list in `docs/security/SECURITY_BASELINE.md` (Sprint 2 section) and `THREAT_MODEL.md`. Highlights:
- Composer TLS restored.
- Enquiry anti-abuse controls and data minimisation (no raw IPs, PII kept out of the audit log, retention, erasure).
- Token-gated client-IP forwarding.
- Server-side HTML sanitiser for CMS content.
- Legal publication guard.
- Media uploads checked by content and re-encoded with GD, stored privately under UUID names. Served only when public, with `nosniff` and a sandboxed `default-src 'none'` CSP (added during the final review).
- Constant-time revalidation secret.
- `security.txt` fails closed.
- The public CSP's `'unsafe-inline'` was re-reviewed and remains an accepted, tracked risk (no third-party scripts).

## 18. Automated test results

| Suite | Result | Evidence |
|---|---|---|
| Pest (backend) | ✅ 129 passed, 514 assertions | `docs/screenshots/sprint-2/testing/backend-pest.txt` |
| Larastan level 5 | ✅ 0 errors | `testing/backend-larastan.txt` |
| Pint | ✅ pass | `testing/backend-pint.txt` |
| Vitest | ✅ 28 passed | `testing/web-vitest.txt` |
| Playwright + axe | ✅ 85 passed, 0 failed, 13 skipped (device-scoped by design) | `testing/web-playwright-e2e.txt` |
| TypeScript, ESLint, contrast | ✅ clean | CI scripts |
| Production build | ✅ 25 routes generated | `pnpm build` |

CI workflow updated for Sprint 2 (log mailer, internal token, higher enquiry limit for E2E). 🟡 **CI hasn't run on GitHub**: there is no remote, by instruction.

## 19. Actual screenshots

`docs/screenshots/sprint-2/` contains real Playwright captures of the running site and admin. The admin MFA secret is masked; sample data uses `[DEV]` names and `example.test` addresses; no credentials appear.
- **Desktop (12):** full homepage, hero, mega menu, About, Services, Software Engineering, Cloud & DevOps, Cybersecurity, AI & Data, Our Approach, Partnerships, Contact.
- **Mobile (5):** full homepage, navigation, service page, contact form, enquiry confirmation.
- **Admin (9):** enquiries dashboard, enquiry list, enquiry detail (with history and notes), service list, service editor, page list, legal draft editor, media library, contact settings.
- **Testing:** Lighthouse reports and score captures (`lighthouse/`), plus test outputs (`testing/`).

## 20. Known issues

1. **Mobile LCP above 2.5 s** in lab conditions (§16).
2. **PostgreSQL `trust` authentication** on this machine (⛔ owner action; §2).
3. **Docker unavailable** (⛔ owner action). The Compose stack, Redis, Mailpit and MinIO weren't validated this sprint.
4. **Manual screen-reader test not done** (§15).
5. Real email delivery (SES) is untested (§13).
6. The contact page shows no direct email, phone or address yet. That's by design until those facts are verified, but it means the form is the only contact route.
7. The Lighthouse runs reused a local API on the same machine; results will differ behind CloudFront and Nginx.

## 21. Deferred functionality

- Industries pages (Sprint 3)
- Our Work, case studies and products (Sprint 3)
- Procurement hub and capability documents (Sprint 4)
- Insights and articles (Sprint 5)
- Activating legacy redirects (at launch)
- Analytics and consent banner (not planned; no tracking now)
- CAPTCHA (only if spam is observed)
- SVG logo master (needs the designer)

## 22. Outstanding business inputs

1. **Company facts to verify:** legal name, Companies House number, registered office, ICO registration, VAT, and the contact email, phone and address to publish.
2. **Enquiry notification recipient:** the real internal inbox (Settings → Company Information → System), then verify it.
3. **Security contact email** for `security.txt`.
4. **Legal review** of the four draft notices, including lawful bases, processors (hosting and email provider) and retention periods (`docs/content/LEGAL_REVIEW_CHECKLIST.md`).
5. **Copy approval:** the service pages, About and Our Approach are *proposed* copy and should be reviewed for accuracy and tone.
6. **Legacy redirect confirmations:** five rows, especially whether the sport-analytics offerings continue.
7. **Positioning and tagline:** still marked proposed and unverified.
8. **Logo:** an SVG master, if available.

## 23. Sprint 3 readiness

**Ready:**
- Content, media and navigation infrastructure, typed CMS sections, the services model (case studies can relate to services), the permissions pattern for new modules, the design system with editorial components, and test harnesses (Pest, Vitest, Playwright + axe, Lighthouse script).

**Recommended before or during Sprint 3:**
1. Your admin actions for PostgreSQL and Docker (§2).
2. Approval to commit the Sprint 2 work (and, if wanted, a private remote).
3. Verified company facts and at least one approved case study or project, so the "Engineering experience" section and Our Work can launch with real content.

**Sprint 3 has not been started.** Awaiting your instructions.
