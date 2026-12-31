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

### ADR-030: Procurement enquiries extend the Enquiries module (Sprint 4)
**Accepted.** A procurement enquiry is an ordinary `enquiries` row (category `procurement`, source `procurement_enquiry`) with a one-to-one `enquiry_procurement_details` row for the procurement-only fields (organisation type, requirement type, services, opportunity title, tender reference, value and currency, deadline, stage, engagement model). It reuses the existing validation, anti-spam, reference numbers, acknowledgement and notification jobs, retention and admin screens; the admin "Procurement Enquiries" screen is a filtered view of the same records. A separate lead table would have created the disconnected lead database the specification forbids and would have to be merged into the Sprint 5 CRM. Opportunities can link back to the enquiry they came from (`procurement_opportunities.enquiry_id`).

### ADR-031: Dompdf for capability statements, isolated from the network and filesystem (Sprint 4)
**Accepted.** Capability statements are rendered server-side by Dompdf 3 from a Blade template. Dompdf met the layout needs (A4, running header and footer, page numbers, tables, embedded Inter, selectable text) without a headless browser, so no Chromium process, sandbox or extra memory is needed on the server, and no paid service is involved. Isolation: remote resources, PHP and JavaScript are disabled; local file access is chrooted to `resources/pdf`, which holds only the licensed fonts (Inter, SIL OFL) and the logo; the template receives a data snapshot whose every value is escaped, so no user-supplied HTML, URL or path reaches the renderer. Limitation: Dompdf produces untagged PDFs, so the output is **not PDF/UA** and is not claimed to be; the HTML pages remain the accessible version of the same information. Revisit (with a controlled Chromium renderer) if tagged PDF becomes a buyer requirement.

### ADR-032: Document versions are immutable files approved by checksum (Sprint 4)
**Accepted.** Each upload or generated statement is a new `procurement_document_versions` row with a UUID storage name, SHA-256 checksum and its own lifecycle (Draft → In Review → Approved → Published; Returned, Superseded, Withdrawn, Expired, Archived). Approved and published versions can't be edited or replaced; a change means a new version and fresh approval, and publishing a version supersedes the previous one. Every transition is recorded in `procurement_document_approvals` inside a transaction. Visibility (Public, Available on Request, Internal Only) is a property of the document, enforced server-side in the API, independent of publication status. A separate document workflow was clearer than generalising the Sprint 3 portfolio workflow, whose claims are text approved by fingerprint rather than files.

### ADR-033: Uploads are quarantined until a person records a security review (Sprint 4)
**Accepted.** No malware scanner is available in this environment (no ClamAV; Docker is unavailable locally). Uploads are accepted as PDF only, decided from the bytes, limited to 20 MB, and rejected if they declare active content (JavaScript, launch actions, embedded files, rich media, XFA). That is a heuristic, **not malware scanning**. Every upload therefore starts `quarantined` and can't be submitted for approval until someone with `procurement.documents.security_review` records a review. Generated capability statements are produced by the platform itself and are cleared automatically. Procurement enquiries do **not** accept attachments; buyers are asked to share documents through a controlled follow-up (spec §27). A scanner should be added before production (Sprint 7/8).

### ADR-034: Restricted documents are delivered by hashed, revocable bearer links (Sprint 4)
**Accepted.** Approving a document request creates an access grant: a 64-character random token (about 380 bits) (stored only as a SHA-256 hash and shown once, in the approval email), bound to the request and to one document version, with an expiry (default 14 days) and a download limit (default 10). The API accepts the token only from the Next.js server (internal token), and `proxy.ts` validates it before rendering so invalid, expired or revoked links get a real 404. Access stops when the grant or request is revoked, the download limit is reached, the version is superseded or expires, the document is withdrawn or archived, or the document is switched to Internal Only. **A bearer link is transferable**: anyone holding it can use it. It is not proof of the recipient's identity. For sensitive documents an administrator can require email verification: a one-time code sent to the approved address opens a 30-minute download session in an HttpOnly cookie. Tokens never appear in audit logs, analytics or referrers (`Referrer-Policy: no-referrer`, `no-store`, `noindex`). Documents are never emailed as attachments.

### ADR-035: Published capability statements snapshot their source data (Sprint 4)
**Accepted.** A capability statement selects services, industries, approved projects and credentials, and takes company facts only from verified, published settings. Generating a version stores the exact data snapshot used and the resulting PDF as an immutable document version. Publishing places it in the document library. If a source claim is withdrawn or a credential expires or is revoked, `procurement:refresh` flags affected statements for review and removes them from distribution, rather than regenerating them silently. Generation for release is blocked while essential facts are missing: the verified legal name, the company description, the selected contact address, at least one published service, and any selected item that is not published, approved or currently verified. Draft previews carry a visible watermark.

### ADR-036: Deadlines keep the tender's timezone; reminders are idempotent (Sprint 4)
**Accepted.** Deadlines are stored as UTC instants (`timestamptz`) together with the IANA timezone the buyer published, and are always displayed in that timezone with its name. One polymorphic `procurement_deadlines` table covers opportunity, requirement, credential, insurance, registration and policy review dates; managed deadlines are synchronised from their source records. `procurement:reminders` runs every 15 minutes and records each sent reminder in `procurement_reminders`, unique on (deadline, offset, due instant). A reminder is sent at most once per offset, moving a deadline re-arms it, and archived, withdrawn or completed records get none. Emails are idempotent through `procurement_mail_log`.

### ADR-037: Readiness progress counts only applicable requirements and is labelled internal (Sprint 4)
**Accepted.** The readiness checklist is seeded with every requirement **Missing** (or under assessment). Progress is calculated as verified ÷ requirements marked applicable, excluding "not applicable" and "under assessment" items, and is labelled "internal preparation progress". It is never shown publicly and is not a compliance or eligibility score. Qualification checklists likewise never compute eligibility: unmet mandatory requirements stay visible, and only a user with `procurement.opportunities.decide` can record a go/no-go decision, submission or award.

### ADR-038: Frontend revalidation is sent immediately and expires tags at once (Sprint 5)
**Accepted.** Investigating the Sprint 4 portfolio flake (§3.2) found three faults in the publication path, all fixed:
1. Revalidation was a queued job, so nothing reached Next.js until a queue worker ran, and the Route Handler used `revalidateTag(tag, "max")` (stale-while-revalidate), so the first request after a change still got stale content. `RevalidateFrontend` now collects tags during the request and sends them in `app()->terminating()`, right after the response. Only a failed call is queued for retry. The Route Handler uses `revalidateTag(tag, { expire: 0 })`, the documented call for webhooks (Next.js 16 `revalidateTag` docs).
2. After any revalidation, every `[slug]` route returned **500 in production**: Next.js regenerated a fallback shell with unknown params, the pages awaited `params` with no Suspense boundary, and the mobile menu read `usePathname()` in the shared header. The six dynamic content pages now export `instant = false` (allowed to block on params), and the menu reads the URL in its own `<Suspense>` child. Concrete paths still prerender, so `notFound()` keeps 404 and `permanentRedirect()` keeps 308.
3. The data layer turned **any** API failure (timeout, 5xx) into "not found". The page then called `notFound()`, and the 404 was stored in the `"use cache"` entry for minutes, hiding published pages. That is what made real pages 404 under load. Detail fetchers and the project list now return `null`/empty only for a genuine API 404 (or 422 for invalid filters) and rethrow everything else, so an outage is never cached.

No delays or retries were added. Evidence: `tests/e2e/publication-consistency.spec.ts` passes 5/5 against a production build with revalidation wired, and fails (stale page served) when revalidation is disabled. `tests/unit/not-found-vs-outage.test.ts` covers the data layer.
Known behaviour (Next.js 16 with Cache Components): the **first** request for a never-seen dynamic path streams the shell, so a missing page can answer `200` with the not-found page and `noindex`, then `404` on the next request. Likewise a first-hit redirect is streamed. A hard first-hit 404 would need a Proxy-level slug check (owner decision, Sprint 6).

### ADR-039: A file-scanning interface with an explicit "unavailable" result (Sprint 5)
**Accepted.** `App\Modules\Files\Scanning\FileScanner` has three implementations, chosen by `FILE_SCANNER`: `none` (default, `UnavailableScanner`), `clamd` (TCP INSTREAM to a ClamAV daemon) and `clamscan` (CLI). Each returns a `ScanResult` of clean, infected or unavailable. Infected files are rejected and never stored. Clean files are cleared with the engine name recorded. **Unavailable keeps the file quarantined** until a person records a security review, so procurement and commercial documents still need a review today. PDF structure checks moved to `PdfInspector` and are described as a heuristic, never as malware scanning. ClamAV is not installed here, so the ClamAV paths are covered by unit tests with fakes only. Installing and verifying a scanner is a **production release blocker** (docs/security/SECURITY_BASELINE.md). PDF name matching is case-sensitive (as PDF names are) with hex escapes. Platform-generated PDFs get structural checks only (`assertPdf()`): scanning their compressed bytes for names produced random false positives that blocked approvals.

### ADR-040: Configurable four-eyes approval, recorded openly when off (Sprint 5)
**Accepted.** `approval_policies` has one row per domain (procurement documents, capability statements, proposals, quotations), each with `four_eyes` (an author may not approve or security-review their own work) and `separate_publisher` (the approver may not also publish or record the submission). Authors are the people who changed the content (`updated_by`, `submitted_by`, the generator), not people who only moved it through the workflow. All policies are **off by default** because the business currently has one administrator. While a policy is off, self-approval is allowed but the approval note records "Self-approved: four-eyes approval is off for …", so it is never silent. While it is on, self-approval throws. Super Administrators change policies on Administration → Approval Policies (`approvals.policies.manage`, audited). System actions (platform-generated PDFs) are exempt and recorded as such.

### ADR-041: One deadline engine and an internal notification centre (Sprint 5)
**Accepted.** CRM tasks, contract dates (start, renewal, expiry, notice, review, milestones), proposal validity and partnership reviews reuse the Sprint 4 `procurement_deadlines` table and `procurement:reminders` (`DeadlineSync::sync()`), so idempotency and timezone handling are shared. Sources implement `Remindable`. CRM and commercial reminders go to the new `NotificationCentre`, which writes Filament database notifications (the admin bell, polled every 60 s) with a dedupe key (unique per user) and an optional email copy to the recipient's own address. Each user sets per-type preferences on Administration → My notifications (in-app on, email off by default). Notifications contain a title and link, never record contents.

### ADR-042: The commercial opportunity owns the commercial value; tenders link by id (Sprint 5)
**Accepted.** A procurement tender keeps the buyer's published value fields. Once a tender has a go decision it can be linked to the sales pipeline, which creates one commercial opportunity (`commercial_opportunities.procurement_opportunity_id`, unique) owning the company's own estimate and probability. Forecasts count the opportunity only, so a tender is never counted twice. The Procurement module stores CRM ids (`organisation_id`, `contact_id`) without Eloquent relations, and Business Development reads commercial tables through `RecordReferences` or plain queries, so the modules don't form a dependency cycle. The admin layer bridges them (conversion and linking actions). The tender status suggests a pipeline stage, shown next to the current stage but never applied automatically.

### ADR-043: Communications are recorded, drafted and queued; the platform is not a mailbox (Sprint 5)
**Accepted.** Communication history records calls, meetings and emails that happened elsewhere, and can draft an email from an approved template (`TemplateRenderer` with a fixed placeholder list, verified company facts only, `[missing: …]` for absent values). Sending is a separate, permission-checked step (`crm.communications.send`) blocked for do-not-contact or suppressed contacts and marketing without consent. Queued mail uses the configured mailer; in development (`log`/`array`) messages stay "Queued (not delivered)". There is no inbox sync, tracking pixel or bulk marketing. Email bodies are plain text, escaped, and attachments may only be cleared commercial document versions.

### ADR-044: Money is decimal, per currency, rounded per line (Sprint 5)
**Accepted.** Amounts are `numeric(15,2)` columns handled with brick/math `BigDecimal`, never floats. `QuotationCalculator` computes each line as quantity × unit price, less the line discount, plus line tax, rounding **half-up to the currency's minor unit on each line**; totals are the sum of the rounded lines. Entered unit prices are stored at currency precision. Tax applies only from an approved `commercial_tax_rates` row, and nothing assumes UK VAT. Values in different currencies are never added together or converted: dashboards and reports list each currency separately (`Money::totalsByCurrency`). Invoiced revenue and cash received are not tracked and are shown as such.

### ADR-045: CRM records are internal only (Sprint 5)
**Accepted.** No public API route exposes organisations, contacts, leads, opportunities, communications or commercial records; a test enumerates the public route list to prove it. Admin access is by permission (about 45 new `crm.*`, `commercial.*`, `partnerships.*`, `reports.*` permissions) and policy, with record-level rules for confidential activities, own-versus-all tasks and confidential commercial documents. Global search uses each resource's scoped query, so it never returns records the user may not open. CSV exports require `reports.export`, are audited and neutralise spreadsheet formulas. Contact personal fields are redacted in the audit log.
