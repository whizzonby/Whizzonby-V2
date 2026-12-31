# Sprint 4 Report: Procurement, Supplier Resource Centre and Tender Collaboration

**Status:** delivered for review, not committed. Sprints 1–3 are committed locally (Sprint 3 = `a8c5a27`). Nothing has been pushed, deployed or registered externally. The live whizzonby.com is unchanged.
**Date:** 31 December 2026.

Status labels used below: **Verified** (implemented and verified), **Implemented, not fully verified**, **Partial**, **Deferred**, **Blocked**.

---

## 1. Executive summary

Sprint 4 adds a procurement centre that is credible because it publishes nothing unverified. Every company fact, registration, credential, insurance policy, document and compliance statement starts private and appears publicly only after an administrator verifies or approves it. When nothing is verified (today's real state), the centre shows the overview, capabilities, tender collaboration and enquiry pages. The supplier profile, document library and compliance pages return 404 and drop out of navigation instead of showing empty sections.

Delivered and verified with tests:
- Eight public routes plus secure document delivery (`/procurement/access/{token}`).
- A document library with Public, Available-on-Request and Internal visibility, immutable checksummed versions, a quarantine-and-review step for uploads, and an approval workflow.
- Restricted document requests with human approval and hashed, expiring, revocable access links, with optional email verification.
- Supplier registrations, credentials and insurance with verification and disclosure controls.
- An internal readiness checklist.
- Capability statement generation (all seven variants) with snapshots and integrity checks.
- An internal tender opportunity register with qualification checklists, requirements, timezone-aware deadlines and idempotent reminders.
- Procurement enquiries built on the existing Enquiries module.
- Eleven Filament screens and a procurement dashboard.

**Tests:**

| Suite | Result |
|---|---|
| Pest | **331 / 331** on the final run |
| Vitest | 39 / 39 |
| Playwright procurement | 62 passed, 8 skipped by design |
| Playwright procurement empty state | 6 / 6 |
| Playwright public site | 101 passed, 13 skipped by design |
| Playwright portfolio | 36 passed; 1 cache-timing failure that passed on rerun |
| Larastan, Pint, ESLint, TypeScript | Clean |
| Production build | Succeeds |
| Composer audit and `pnpm audit --prod` | Clean after updating vulnerable packages |

**Not met:**
- **Mobile LCP is 2.9–3.3 s against a 2.5 s target, and mobile performance is below 90 on the home page (85) and the enquiry page (86).** Scores in this session aren't comparable with the earlier runs, because the host was much less loaded (§30).
- Docker is still unavailable on this machine.
- No malware scanner exists; uploads are quarantined for manual review instead.
- Manual screen-reader testing has not been done.

**Public content readiness differs from functional completion.** None of the company facts, registrations, insurance or certifications are verified, so in production the procurement centre would currently show only its four always-available pages. The owner's checklist is in [docs/business/PROCUREMENT_OWNER_ACTIONS.md](docs/business/PROCUREMENT_OWNER_ACTIONS.md).

## 2. Sprint 3 remediation results

| Item | Result | Status |
|---|---|---|
| 3.1 Version control | The Sprint 3 baseline was committed as `a8c5a27` after approval. The Sprint 4 working tree was secret-scanned (see §26); `.env`, private storage, fixture ledgers and evidence files are git-ignored. | Verified |
| 3.2 PostgreSQL security | [POSTGRESQL_HARDENING.md](docs/deployment/POSTGRESQL_HARDENING.md) has backups, inventory, credential migration, SCRAM-SHA-256, restricted `listen_addresses`, verification and rollback steps. It hasn't been run: the server is shared with unrelated applications and needs the owner's superuser action. Local `trust` authentication is documented as unacceptable for production. | Blocked (owner action) |
| 3.3 Docker and Redis | The Docker Desktop WSL engine still doesn't start. Native development continued (database cache and queue, log mailer). **The Compose environment (Redis, MinIO, Mailpit, workers) has not been tested.** | Blocked (machine) |
| 3.4 Invalid preview HTTP status | `proxy.ts` validates `/preview/{token}` and `/procurement/access/{token}` against the API before rendering, so invalid, expired, revoked or unauthorised tokens get a **real 404**, with `no-store`, `noindex, noarchive` and `no-referrer`. Checked with live HTTP responses (guessed, malformed and revoked tokens return 404) in Playwright and curl. | Verified |
| 3.5 Filament font 404 | Cause: Filament builds the font CSS path with `DIRECTORY_SEPARATOR`, so on Windows the URL became `/fonts/filament/filament/interindex.css`. `App\Filament\Support\PortableFont` rewrites it on Windows only (no vendor edits). The login page now links `/fonts/filament/filament/inter/index.css`, which returns 200. Linux servers were never affected. | Verified |
| 3.6 Mobile performance | The interactive desktop mega menu is now a separate chunk loaded only on desktop-width screens (`desktop-nav-loader.tsx`); phones render a server-side link list and never download Radix NavigationMenu. Measured before and after under identical settings on 15 December, **the score did not improve materially** (see §30). | Partial |
| 3.7 Portfolio publication | All seven candidates remain private drafts. Procurement works without any approved project (statements omit the experience section; tested). | Verified |

## 3. Procurement research findings

Full notes, sources and access dates: [docs/business/PROCUREMENT_RESEARCH.md](docs/business/PROCUREMENT_RESEARCH.md). Key points:
- **UK:** the Procurement Act 2023 regime uses the **Central Digital Platform** (Find a Tender), where suppliers register and keep core information. Scotland has separate arrangements. Contracts Finder continues for some lower-value notices. Registration doesn't qualify a supplier for any particular contract.
- **UNGM:** Basic registration is free and needs no documents; Levels 1 and 2 apply only to some agencies and higher values.
- **World Bank and AfDB:** corporate procurement has its own vendor registration; project-financed procurement is run by borrowers, and bidders don't need prior registration with the bank.
- **EU TED:** a publication platform. EU-specific rules apply only to EU tenders Whizzonby chooses to pursue.
- No portal was scraped, logged into or registered with.

## 4. Architecture changes

- A new **Procurement** module (`app/Modules/Procurement`) in the existing modular monolith. No new services; Next.js 16, Laravel 13, Filament 5 and PostgreSQL are unchanged. Versions were checked from lock files: Next 16.5.1, React 19.3.1, Laravel 13, Filament 5.12, Livewire 4.4.14, Dompdf 3.1.
- **ADR-030 to ADR-037** in [ARCHITECTURE_DECISIONS.md](docs/architecture/ARCHITECTURE_DECISIONS.md): enquiries reuse, Dompdf isolation, immutable versions, upload quarantine, bearer-link delivery, statement snapshots, deadline timezones and idempotent reminders, readiness scoring.
- Cross-module reads go only through public read models (`PublicSettings`, `PublicContent`, `PublicPortfolio`, `PublicProcurement`): [MODULE_BOUNDARIES.md](docs/architecture/MODULE_BOUNDARIES.md).
- **Dependency security updates** made this sprint (patch and minor versions within existing constraints): Symfony 7.4.26→7.4.28, Livewire 4.4.13→4.4.14 (critical advisory), Guzzle 8.7→8.9, egulias/email-validator, league/commonmark, masterminds/html5, nesbot/carbon, nette, openspout, eloquent-power-joins. The full Pest suite was re-run afterwards (331 / 331 on the final run).

## 5. Database changes

One migration, `2026_12_17_000100_create_procurement_tables`, creates 28 tables and alters no existing table. Migrate, rollback and migrate again were all tested clean on PostgreSQL. The schema, ER diagram, deletion policies, indexes and retention are in [DATABASE_ARCHITECTURE.md](docs/architecture/DATABASE_ARCHITECTURE.md#sprint-4-procurement-centre).

## 6. Procurement resource centre

**Verified.** `/procurement` has an editorial hero, introduction, seven capability rows, supplier information links (only for sections with content), target sectors (with a note that listing a sector implies no contracts), approved experience (only when published), the capability statement (only when an approved one is published), compliance, tender collaboration and enquiry CTAs. The primary CTA is "Discuss a procurement requirement" and the secondary is "Explore our capabilities". No government or institutional logos are used.

Route structure (final): see [INFORMATION_ARCHITECTURE.md](docs/design/INFORMATION_ARCHITECTURE.md#sprint-4-status-procurement-centre).

## 7. Supplier profile

**Verified.** The profile reads company facts from the existing Company Settings and verification architecture, so there is no second copy. Each fact appears only when verified and public. The page returns 404 until the legal name is verified. Registrations, company credentials and insurance appear only when verified, current and approved for display. Identifiers, policy references and amounts need separate disclosure approval. Individual qualifications are never shown as company accreditation. There are official verification links, including Companies House for the company number. The page shows no director, shareholder, residential, bank or tax data.

## 8. Document management

**Verified.** Documents have a category, Visibility (Public / Available on Request / Internal Only, enforced server-side in the API read model and the download routes) and lifecycle data (owner, uploader, reviewer, approver, publisher, version, SHA-256 checksum, issue, review and expiry dates, change summary). Files go to the private `procurement_documents` disk under UUID names. Only PDFs are accepted, detected from the bytes, up to 20 MB, and PDFs declaring JavaScript, launch actions, embedded files, rich media or XFA are rejected. That check is **not malware scanning** (see §26).

**Change made during this review:** an access link issued while a document was Available on Request kept working after the document was switched to **Internal Only**. Grants now re-check visibility on every use, and a regression test was added.

## 9. Document versioning and approvals

**Verified.** Draft → In Review → Approved → Published, plus Returned, Superseded, Withdrawn, Expired and Archived. A version's file can never change and its metadata is frozen once submitted; model guards reject direct status writes. Publishing a new version supersedes the old one, and any access links bound to the old version stop working (tested). Every step is recorded in an append-only approval history with user, time and note (screenshot `admin-11`). Editing and approval are separate permissions.

## 10. Restricted document requests

**Verified.** `/procurement/document-request` collects name, work email, organisation, optional job title, country and procurement reference, purpose, and a privacy acknowledgement. It reuses the honeypot, timing check and rate limits (5 per hour and 20 per day per IP by default; confirmed working when the E2E runs hit the limit). Each request gets a `DR-XXXXXXXX` reference and is **never approved automatically**. Admins can assign requests, add internal notes, approve with an expiry and download limit, decline (with optional notice), or revoke; all of it is audited. Retention is in §27.

## 11. Secure document delivery

**Verified.**
- **Tokens:** 64-character random tokens (about 380 bits), stored only as SHA-256 hashes and bound to one request and one document version. They expire (default 14 days) and have a download limit (default 10). They can be redeemed only by the Next.js server, using the internal token.
- **Response headers:** `private, no-store`, `noindex, noarchive` and `Referrer-Policy: no-referrer`. The page has no social metadata, and tokens never appear in audit logs. Downloads are recorded per grant.
- **When access stops:** on revocation, expiry, reaching the download limit, the request no longer being approved, the version being superseded or expiring, the document being withdrawn or archived, or the document becoming Internal Only.
- **Optional email verification:** a 6-digit code valid for 10 minutes, with 5 attempts per code and 5 codes per link, opens a 30-minute HttpOnly session.

**Security model, stated plainly:** an access link is a **bearer link**. Anyone holding it can use it until it expires. It does not prove the recipient's identity unless email verification is enabled for that document. Documents are never emailed as attachments.

Tests cover expired, guessed, malformed, revoked, superseded, cross-document, internal-only and over-limit tokens, at both API and HTTP level.

## 12. Compliance centre

**Verified.** `/procurement/compliance` publishes only approved statements, each labelled with its basis: implemented control, internal commitment, approved policy or independent credential. A policy therefore never reads as a certification. Verified credentials, insurance and registrations appear under the profile's rules. Four draft statements describing controls that really exist in this platform are seeded as **Draft** and unpublished. The page makes no ISO 27001, ISO 9001, Cyber Essentials, SOC 2, PCI DSS, GDPR-certification or clearance claims and shows no list of missing certifications.

## 13. Supplier registrations

**Verified.** Procurement → Supplier Registrations stores platform, official URL, jurisdiction, type, identifier, status (Not Started … Not Applicable), dates, responsible person, private evidence, notes, verification and public visibility. There is no password field. Nothing was registered and no external account was created.

## 14. Credentials and insurance

**Verified.** Credentials separate company certifications from individual qualifications, need verification before display, and drop out of public claims when expired, revoked or withdrawn. Insurance stores type, provider, reference, amount, currency, scope, dates, private evidence and verification. The policy reference and amount stay private unless disclosure is approved. No coverage amounts were entered except labelled fixtures.

## 15. Procurement readiness dashboard

**Verified.** The seeded checklist covers corporate information, registrations, insurance, certifications, security, data protection, continuity, quality, accessibility, social value, environment, finance, case studies, statements and contacts. **Every item starts Missing** (or under assessment). Progress is verified ÷ applicable, shown only in the admin and labelled "Internal preparation progress … Not a compliance or eligibility score". The procurement overview page shows real counts and lists upcoming deadlines (in each deadline's own timezone) and outstanding requirements.

## 16. Capability statement generation

**Verified.** Dompdf runs server-side with no network access, a chroot to `resources/pdf`, and escaped data only (ADR-031). It supports all seven variants: Corporate, Public Sector, International Development, Software Engineering, Cloud and DevOps, Cybersecurity, and Technology Partnership.

**Statement rules:**
- Content comes only from approved sources.
- Generation for release is blocked when essential facts are missing: legal name, description, contact, a published service, or any unapproved selection.
- Drafts carry a watermark and banner.
- Approved PDFs are immutable versions with a stored data snapshot, and are published into the document library.
- `procurement:refresh` flags and withdraws statements whose source claims lapse.

**Admin:** template, audience, services, industries, projects, credentials, contact, preview, approve, publish, version history and withdrawal.

## 17. PDF visual quality review

**Verified with the limitations listed below.** Nine development samples are in [docs/screenshots/sprint-4/pdfs/](docs/screenshots/sprint-4/pdfs/): all seven variants plus long-content and missing-optional stress cases, each watermarked "DEVELOPMENT SAMPLE" with `[DEV FIXTURE]` data.

**Automated checks** (`scripts/pdf-qa.py`): A4 size, embedded subset fonts (Inter, Manrope), "Page n of N" on every page, no clipping, no overlapping lines, the watermark on every page, selectable text, and no near-empty pages. **All nine pass.**

**Manual review** of every page image in `pdfs/pages/`: layout, hierarchy, tables, headers and footers are consistent, with no broken images or blank pages.

**Limitations:**
- The corporate and public-sector statements end with a short fourth page carrying only the contact panel and disclaimer (kept together on purpose). A tighter layout could fit them on three pages.
- The PDFs are **untagged**, so they are **not PDF/UA** and aren't claimed to be; the HTML pages are the accessible version.
- Accents are teal rather than violet, per your decision that the logo stays the only violet element.

## 18. Tender collaboration

**Verified.** `/procurement/tender-collaboration` explains collaboration models (subcontracting, joint tenders, consortium participation, specialist engineering, cloud, security, mobile, integration, discovery, support) and how to start a discussion ("Discuss a tender collaboration"). It doesn't claim any existing partnership, consortium or framework membership.

## 19. Procurement enquiries

**Verified.** `/procurement/enquiry` asks only for what an initial enquiry needs. It covers organisation type, requirement type, services, opportunity title, tender reference, value with currency (currency required if a value is given), deadline, stage, engagement model and a privacy acknowledgement. It is stored as an ordinary enquiry plus `enquiry_procurement_details` (ADR-030); Procurement → Procurement Enquiries is a filtered view. **No attachments**: buyers are asked to share documents through a controlled follow-up (§27 of the specification).

## 20. Tender opportunity management

**Verified.** The register is internal only, with all §28 fields. Values are stored only when the buyer published them. Deadlines are stored with their timezone, and an opportunity can link to its originating enquiry. The lifecycle runs Identified → … → Archived. Recording a submission, award or go/no-go needs `procurement.opportunities.decide`, and nothing changes status automatically. No public route exists for opportunities (tested).

## 21. Qualification checklist

**Verified.** Each opportunity has a configurable checklist (the 15 areas from §30). Each item has a mandatory flag, an outcome (Met / Not Met / Unknown / Not Applicable), evidence and notes. Unmet mandatory items stay visible on the record ("Unresolved mandatory checks"). The checklist never computes eligibility, and only an authorised user records the decision.

## 22. Deadlines and reminders

**Verified.** One deadline table covers clarification, submission, internal review, document preparation, partner response, credential, insurance, registration and policy-review dates. Each deadline stores a UTC instant plus its IANA timezone and is displayed in that timezone, for example "12 Jan 2027, 12:00 (Africa/Nairobi)". Reminders go out at 30, 14, 7 and 3 days and 24 hours before each deadline (configurable). They are sent once per offset (unique ledger), re-armed if the deadline moves, and never sent for archived, withdrawn or completed records. They run on the scheduler every 15 minutes via the queue. Idempotency and timezone handling are tested.

## 23. Administration improvements

The Procurement navigation group contains: Overview, Opportunities, Procurement Enquiries, Document Requests, Document Library, Capability Statements, Supplier Registrations, Certifications & Credentials, Insurance, Readiness Checklist, Deadlines & Reminders and Compliance Statements. Every screen carries guidance notes on what may and may not be recorded or claimed.

## 24. API endpoints

The 13 procurement paths are documented in [OPENAPI.yaml](docs/api/OPENAPI.yaml) (version 1.3.0-sprint4):
- **Reads:** overview, profile, capabilities, documents, document by slug, public file and compliance.
- **Submissions:** enquiries and document requests.
- **Access links:** four endpoints that accept only the internal token.

Public responses use explicit field allowlists. Internal documents, opportunities, policy numbers, storage paths, tokens, approvers and notes are never exposed; this is tested in Pest and E2E. Rate limits and cache headers apply.

## 25. Email notifications

**Implemented, not fully verified.** HTML and plain-text templates exist for:
- Procurement enquiry acknowledgement and internal notification (the existing enquiry mail, extended).
- Document request acknowledgement and internal notification.
- Access approved (with the link).
- Request declined.
- Document approval requested.
- Reminders for tender deadlines, credential expiry, insurance expiry and policy reviews.

User content is escaped, and delivery is idempotent through `procurement_mail_log`. Internal emails go only to a verified recipient setting.

**Verified locally:** rendering and queueing with the `log` mailer, in tests. **Not verified:** real delivery and SES. No email was sent to an external recipient.

## 26. Security improvements

- **Access control:** server-side policies for every procurement model, with separate permissions for editing, approving, publishing, verifying and deciding ([ACCESS_CONTROL.md](docs/security/ACCESS_CONTROL.md)). Content managers can't open confidential evidence or restricted files.
- **IDOR prevention:** no public route serves anything except Public, published, current, cleared versions.
- **Token protection:** token hashing, expiry, revocation and uniform 404s.
- **Uploads:** quarantine with byte-level validation; path traversal is prevented because storage names are UUIDs and filenames are never used as paths.
- **PDF rendering:** SSRF and local file access are blocked.
- **Audit and rate limiting:** sensitive actions are audited, and requests, codes and access are rate limited.
- **Threat model:** STRIDE for procurement in [THREAT_MODEL.md](docs/security/THREAT_MODEL.md), updated with the Internal Only grant fix.
- **Malware handling:** no scanner is available (no ClamAV; Docker unavailable). Every upload is quarantined until someone with `procurement.documents.security_review` records a review. MIME and active-content checks are **not** described as malware scanning. A scanner should be added before production.
- **Secret scan:** gitleaks found **no leaks in the three commits**. A working-tree scan found 51 matches in 30 files, all git-ignored (`.env`, `.env.local`, `.next/` build output, `vendor/` sample data, PHPStan cache). Nothing that would be committed contains a secret.

## 27. Data protection and retention

Personal data (requests, grants, download events, enquiries) is kept separate from corporate records (documents, registrations, credentials, insurance, opportunities). `procurement:prune` runs daily.

**Proposed retention, pending owner and legal review; none of these is a statutory period:**

| Data | Proposed retention |
|---|---|
| Decided requests and their grants | 730 days after the decision |
| Declined requests | 180 days |
| Spam | 30 days |
| IP hashes | 30 days |
| Download logs | 730 days |
| Mail log | 90 days |

Corporate records are never deleted automatically, which preserves legitimate retention needs and legal holds. Enquiries follow the existing enquiry retention. The privacy notice draft needs updating for document requests and access links; it is listed as an owner and legal action and nothing was published.

## 28. SEO

- **Metadata:** unique titles, descriptions, canonicals, breadcrumbs, Open Graph and structured data (Organization only from verified facts; no credentials or endorsements in JSON-LD, which is tested).
- **Sitemap:** procurement pages enter the sitemap only while they have content (checked through the API sitemap). The XML sitemap is empty outside an indexable production build, by design.
- **Excluded from indexing:** access links, downloads, the request form and confirmations, and previews are `noindex` and robots-disallowed, with no social metadata.
- **Lighthouse SEO 69** is caused only by the deliberate `noindex` on non-production builds.

## 29. Accessibility

**Automated:** axe (WCAG 2.0/2.1/2.2 A and AA rules) reports zero violations on all eight procurement pages, the secure access page, and both forms in their error states. Further checks pass for keyboard operation of the desktop menu (open with Enter, Escape returns focus), the mobile menu dialog, no horizontal scroll at 320 px, and text plus icon for access status (never colour alone). Lighthouse accessibility scores 100.

**Not done:** manual screen-reader testing (NVDA, VoiceOver). Full conformance is **not** claimed. The PDFs are untagged (§17).

## 30. Performance results

Lighthouse 12.8.2 with default settings (mobile uses simulated throttling: 4× CPU, slow 4G), run against a local production build (`next start`, port 3100) with the API and `[DEV FIXTURE]` data. Mobile figures are the median of 3 runs; desktop is a single run. Nothing was tuned for the score. Evidence: [docs/screenshots/sprint-4/lighthouse/sprint4-final/](docs/screenshots/sprint-4/lighthouse/sprint4-final/).

| Page | Mobile perf (runs) | LCP | TBT | CLS | A11y | BP | SEO* | Desktop perf (LCP) |
|---|---|---|---|---|---|---|---|---|
| Home | **85** (85, 87, 76) | 3.3 s | 300 ms | 0 | 100 | 100 | 69 | 100 (0.7 s) |
| Procurement overview | **90** (90, 92, 90) | 3.1 s | 192 ms | 0 | 100 | 100 | 69 | 100 (0.7 s) |
| Supplier profile | **93** | 3.1 s | 136 ms | 0 | 100 | 100 | 69 | 100 (0.7 s) |
| Capabilities | **92** | 3.1 s | 152 ms | 0 | 100 | 100 | 69 | 100 (0.7 s) |
| Document library | **94** | 2.9 s | 116 ms | 0.027 | 100 | 100 | 69 | 100 (0.6 s) |
| Compliance | **93** | 3.0 s | 117 ms | 0 | 100 | 100 | 69 | 100 (0.7 s) |
| Tender collaboration | **90** | 3.2 s | 151 ms | 0.022 | 100 | 100 | 69 | 100 (0.7 s) |
| Procurement enquiry | **86** (90, 80, 86) | 3.3 s | 267 ms | 0 | 100 | 100 | 69 | 100 (0.7 s) |

\* SEO is 69 only because non-production builds send `noindex` deliberately.

**Against the targets:**
- **Mobile performance 90+:** met on 6 of 8 pages; home (85) and enquiry (86) fall short.
- **Accessibility 95+:** met on all pages (100).
- **SEO 95+:** not applicable until a production build is indexable.
- **LCP ≤ 2.5 s:** **not met on mobile**; it is 2.9–3.3 s, set by the hero heading or image under simulated slow 4G. Desktop LCP is about 0.7 s.
- **CLS ≤ 0.1:** met (at most 0.027).
- **INP:** remains a field target; there is no field data.

**Comparability warning (important):** the earlier Sprint 4 runs (`baseline/` and `final/`, 15 December) scored about 60 on mobile with the same Lighthouse version and settings. Lighthouse recorded a host CPU benchmark index of about **350** for those runs, against **1,170–1,285** today: the machine was heavily loaded then (dev server, test runs). Simulated throttling applies a fixed 4× slowdown on top of whatever the host can do, so **the two sets can't be compared, and most of the improvement comes from host conditions, not code**. The one code change aimed at mobile JavaScript (the desktop mega menu no longer loads on small screens) measured no material difference in the like-for-like 15 December pair (home 60 → 59, TBT 1,267 → 1,237 ms). The JavaScript transferred on procurement pages without forms is 170 KB, against 218–219 KB on pages with forms or the home page. Real-device field data (Sprint 6 analytics or a CrUX origin report after launch) is needed before calling mobile performance resolved.

## 31. Automated test results

| Suite | Result |
|---|---|
| Pest (PostgreSQL) | **331 / 331** (1,356 assertions) on the final full run, after the dependency updates and all fixes. There are 125 procurement tests in total. |
| Larastan | 0 errors |
| Pint | passes (3 files reformatted this session) |
| Composer audit | 48 advisories in 17 packages found; **0 after updates** |
| `pnpm audit --prod` | no known vulnerabilities |
| TypeScript, ESLint | clean |
| Vitest | **39 / 39** (Sprint 3 route expectations updated for the new procurement routes) |
| Playwright `procurement.spec.ts` (with fixtures) | **62 passed**, 8 skipped by design (desktop-only or mobile-only) |
| Playwright `procurement-empty.spec.ts` (no fixtures) | **6 / 6** |
| Playwright `public-shell.spec.ts` (no fixtures) | **101 passed**, 13 skipped by design |
| Playwright `portfolio.spec.ts` (portfolio fixtures) | **36 passed**; 1 failed on the first visit after publishing fixtures (cache timing) and passed on immediate rerun |
| Production build | succeeds |

**Fixes made from test findings this session:**
- **Seeder order:** a fresh install would have lost the footer legal links and kept the Procurement menu hidden. Now fixed and covered by a test.
- **Internal Only grant leak:** fixed, with a test.
- **Page count wording:** "1 pages" now reads "1 page" on the access page.
- **Test data needs:** different specs need different fixture states (procurement fixtures publish `[DEV FIXTURE]` company facts that the public-site test correctly rejects). The commands are documented.

## 32. Screenshots and sample PDFs

All are in [docs/screenshots/sprint-4/](docs/screenshots/sprint-4/), captured from the running application with `[DEV FIXTURE]` data (`scripts/capture-sprint4.mjs`):
- `public/` (15): updated homepage, landing, supplier profile, capabilities, document library, compliance, tender collaboration, enquiry, document request, request confirmation, secure download, email-verification step, invalid link (real 404), procurement menu, industry-page link.
- `mobile/` (6): landing, supplier profile, document directory, enquiry, document request, procurement navigation.
- `admin/` (23): dashboard, opportunity list and editor, qualification checklist, tender requirements, opportunity deadlines, status history, deadline management, document library, version history, approval history, document requests, request review, access grants, procurement enquiries, registrations, certifications, insurance, readiness, compliance statements, capability statements, statement editor, statement versions.
- `pdfs/`: nine sample PDFs, a page image of every page, and `qa-report.json`.
- `lighthouse/`: baseline, earlier final runs, and `sprint4-final/` (this session).

**Notes on the screenshots:**
- Public screenshots come from the dev server, so the small Next.js dev indicator ("N") is visible.
- The PDF preview is shown as rendered page images, because headless Chromium can't screenshot its PDF viewer.
- The hero photograph is the licensed stock image from Sprint 2 and isn't presented as Whizzonby staff.

## 33. Business readiness status

| Area | Status |
|---|---|
| Company facts verified and published | **Not done** (owner) |
| Procurement contact | **Not set** |
| Supplier registrations (Central Digital Platform, UNGM, others) | **None**; decisions pending |
| Insurance | **Not recorded** |
| Certifications (e.g. Cyber Essentials) | **None** |
| Approved policies | **None**; three draft structures in `docs/business/policy-drafts/` |
| Capability statement approved | **No** (needs company facts first) |
| Approved case studies | **None** (Sprint 3 candidates are unverified) |

Registers: [readiness checklist](docs/business/PROCUREMENT_READINESS_CHECKLIST.md) · [supplier registration register](docs/business/SUPPLIER_REGISTRATION_REGISTER.md) · [document approval register](docs/business/PROCUREMENT_DOCUMENT_APPROVAL_REGISTER.md).

## 34. Known issues

1. Mobile LCP is above 2.5 s on every page, and mobile performance is under 90 on home and enquiry; lab scores depend heavily on host load (§30).
2. No malware scanner; manual security review is required for every upload.
3. Approvals are not four-eyes by default (one person may upload and approve); this is an owner decision.
4. Capability statement PDFs are untagged (not PDF/UA).
5. Docker Compose, Redis, MinIO and Mailpit are untested (machine limitation).
6. Real email and SES delivery are unverified.
7. The `proxy.ts` token check is a HEAD request to the API; if the API is unreachable the link returns 404 (fails closed).
8. The portfolio E2E can fail once right after fixtures are published, because the page is cached.
9. A fixture company number links to Companies House (labelled fixture data, development only).

## 35. Deferred functionality

- **Not built, by specification:** full CRM (Sprint 5), tender scraping, automated bid writing or submission, external registration automation, AI-generated declarations, customer accounts, billing, newsletter automation, advanced analytics and production deployment.
- **Recommended for later sprints:** procurement attachments, deferred until scanning exists, and a malware scanner (Sprint 7/8).

## 36. Outstanding owner decisions

Consolidated in [docs/business/PROCUREMENT_OWNER_ACTIONS.md](docs/business/PROCUREMENT_OWNER_ACTIONS.md). The most important:
1. Verify company facts and set the procurement contact and notification recipient.
2. Decide on Central Digital Platform, UNGM, Cyber Essentials and ICO fee status, and record insurance.
3. Approve or change the retention periods, the access-link lifetime and download limit, and four-eyes approval.
4. Arrange legal review of the privacy notice and any policies.
5. Review and publish the draft compliance statements; generate and approve the corporate capability statement.
6. Run the PostgreSQL hardening procedure; repair Docker virtualisation.
7. **Approve committing Sprint 4.**

## 37. Sprint 5 readiness

The CRM can attach without restructuring. Procurement enquiries are ordinary enquiries, and opportunities already carry `enquiry_id`, `responsible_user_id`, status history and requirements. Sprint 5 will add nullable `organisation_id` and `contact_id` references, treat opportunities as or link them to pipeline records, and attach capability statements to proposals. Intended relationships are in [DATABASE_ARCHITECTURE.md](docs/architecture/DATABASE_ARCHITECTURE.md) and [MODULE_BOUNDARIES.md](docs/architecture/MODULE_BOUNDARIES.md). No second lead store exists.

**Work stops here until you give further instructions.**
