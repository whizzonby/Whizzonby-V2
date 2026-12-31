# Sprint 5 implementation report: administration, business development CRM and commercial management

**Date:** 31 December 2026 · **Branch:** `main` (uncommitted; awaiting approval) · **Specification:** `Sprint 5`

The live whizzonby.com was not touched. No real email, proposal, tender or contract was sent, submitted or signed. Every sample record is a labelled `[DEV FIXTURE]` using `example.test` addresses.

## 1. Executive summary

Sprint 5 adds the internal business system the specification asks for: an executive dashboard; unified organisations and contacts with duplicate detection and merging; leads, enquiry conversion and a qualified sales pipeline (table and accessible Kanban); activities, tasks, a follow-up calendar and communication history with templates; partnerships; proposals, quotations and a contract register with versioned, approved PDFs; private commercial documents; per-currency revenue forecasting; four reports with CSV export; global search; internal notifications; and about 45 new permissions. All of it is internal: no public endpoint exposes CRM or commercial data.

The Sprint 4 remediation found and fixed a **production-only defect bigger than the original flake**. After any content revalidation, every public detail page (`/services/…`, `/industries/…`, `/our-work/…` and others) returned **500**, and API timeouts were being cached as **404s**. Neither had ever been exercised locally, because `next dev` doesn't cache and revalidation wasn't wired in the local environment. Both are fixed, with a meaningful regression test (§2).

Quality gates: backend Pest **449/449**, Larastan 0 errors, Pint clean; frontend Vitest 45/45, typecheck and ESLint clean, production build OK; Playwright **201 passed, 0 failed** against a production build. Composer audit clean (after a patch update); pnpm production dependencies clean.

**What needs the owner:** verify company facts and tax registration, decide approval thresholds and retention, provide a malware scanner and SES for production, and approve the commit ([docs/business/CRM_OWNER_ACTIONS.md](docs/business/CRM_OWNER_ACTIONS.md)).

## 2. Sprint 4 remediation

| § | Item | Result |
|---|---|---|
| 3.1 | Version control | Sprint 4 committed as `a14f2c8` with approval. Secret scan (gitleaks, whole tree) found 56 matches, **all in git-ignored files** (`.env`, `.env.local`, `vendor/`, `storage/`, `.next/`); none in committable files. Private storage, evidence and fixtures are git-ignored. Nothing pushed (no remote). |
| 3.2 | Portfolio cache timing | **Root causes found and fixed** (ADR-038): (1) revalidation was queued and used stale-while-revalidate, so it is now sent immediately after the response with `revalidateTag(tag, { expire: 0 })`; (2) after revalidation Next.js regenerated a fallback shell with unknown params, and every `[slug]` page returned **500** (fixed with `instant = false` on the six dynamic pages and a Suspense boundary around `usePathname()` in the mobile menu); (3) the data layer turned timeouts and 5xx errors into "not found", which were then cached as 404 (now only a genuine 404 means not found). No delays or retries were added. `publication-consistency.spec.ts` passes **5/5** against a production build with revalidation wired, and **fails** when revalidation is disabled, so it detects the original bug. It runs in its own Playwright project after the others, so unpublishing a shared fixture can't disturb parallel tests. Unit test `not-found-vs-outage.test.ts` (4 cases). |
| 3.3 | PostgreSQL | Re-inspected read-only: the owner has **applied** the hardening (`scram-sha-256` for all entries, `listen_addresses = 'localhost'`). Nothing changed by development. Remaining owner actions are in POSTGRESQL_HARDENING.md. |
| 3.4 | Docker / Redis | Docker CLI not installed; WSL 2 present with **no distribution**. Compose **not validated**. Redis, MinIO, Mailpit and containerised workers are **not verified**. Reproducible procedure: [docs/deployment/LINUX_VALIDATION.md](docs/deployment/LINUX_VALIDATION.md). |
| 3.5 | Malware scanning | Reusable `FileScanner` interface (none / clamd / clamscan, ADR-039) used by procurement and commercial uploads. No scanner here, so uploads stay quarantined until reviewed; infected results are rejected. Listed as a **production release blocker** with an EICAR verification procedure. MIME and PDF structure checks are described as heuristics, never as scanning. |
| 3.6 | Approval separation | Configurable four-eyes and separate-publisher policies for procurement documents, capability statements, proposals and quotations (ADR-040). Off by default (one administrator); self-approval is **recorded in the approval note**, never silent; refused when on. 14 tests. |
| 3.7 | Mobile performance | Re-measured with the same Lighthouse 12.8.2 settings on a comparable host (benchmark index 1,330–1,390 vs ~1,170 in Sprint 4; the home run was 918 because dependency audits overlapped it). Home 85 → 86, procurement 90 → 92, supplier profile 93 → 92, documents 94 → 92. **No material change**, within run-to-run noise, and no improvement is claimed. Field data is still needed. Evidence: `docs/screenshots/sprint-5/lighthouse/`. |
| 3.8 | Email | Queued architecture kept. SES set-up and approval-gated verification procedure in [docs/deployment/EMAIL_DELIVERY_SES.md](docs/deployment/EMAIL_DELIVERY_SES.md). **No real email sent**; delivery not verified. |

## 3. Architecture changes

New modules `BusinessDevelopment`, `Commercial`, `Notifications` and `Files`, plus `Identity\Approvals`. Cross-module rules: Enquiries → CRM by event only; Procurement stores CRM ids without relations; the CRM reads commercial records through `RecordReferences`; the Filament layer is the only place that combines modules. The Sprint 4 deadline engine is shared (ADR-041). ADRs 038–045 record the decisions ([ARCHITECTURE_DECISIONS.md](docs/architecture/ARCHITECTURE_DECISIONS.md), [MODULE_BOUNDARIES.md](docs/architecture/MODULE_BOUNDARIES.md)).

## 4. Database changes

Three migrations (governance and notifications; business development; commercial), 34 new tables and four columns added to existing tables (`capability_statements.submitted_by`, `leads.converted_opportunity_id`, `procurement_opportunities.organisation_id` and `contact_id`), each tested up → down → up. Decimal money, `timestamptz`, append-only histories, immutable versions with `restrict`, `is_fixture` on business tables, and unique keys that make conversion and tender linking idempotent. ER diagram in [DATABASE_ARCHITECTURE.md](docs/architecture/DATABASE_ARCHITECTURE.md).

## 5. Administration UX improvements

Navigation regrouped by job (Overview, Business Development, Commercial Management, Procurement, Partnerships, Website Management, Reports, Administration, Settings), with Portfolio folded into Website Management. Workflow actions sit in record headers as short modals; history lives in tabs; empty states say what to do next; money appears only with financial permission and always with its currency; the notification bell is enabled. Documented in [ADMIN_INFORMATION_ARCHITECTURE.md](docs/design/ADMIN_INFORMATION_ARCHITECTURE.md) and DESIGN_SYSTEM.md.

## 6. Executive dashboard

Period filter (7/30/90/365 days or custom); counts for new and unassigned enquiries, qualified leads, active opportunities, proposals awaiting review and submitted, overdue follow-ups, active partnerships, tender deadlines in 14 days, and pending document requests, each linked and permission-gated. A commercial values table keeps estimated, weighted (forecast), quoted and contracted values separate and per currency, and shows "Invoiced revenue and cash received: not tracked here". No growth percentages or demo figures. The empty state was captured before fixtures existed.

## 7. Organisation management

Types, relationship statuses and multiple relationship types, industry, website, registration number, owner and tags. Contacts, opportunities and activities appear as tabs, and related commercial records are listed. Organisations are archived rather than deleted.

## 8. Contact management

Source and purpose required; role, preferred channel, marketing status (unknown until opt-in), do-not-contact with reason. Privacy actions: opt out (permanent hashed suppression), legal hold, export, erase (blocked under hold). Personal fields are redacted from the audit log.

## 9. Duplicate detection

Organisations match on registration number, website domain, email domain and normalised name (with strength); contacts on email. Hints appear on create and edit pages and in the conversion dialog. **Merge** (Administrators) shows a preview, re-points every reference in one transaction, keeps the more restrictive marketing status, and leaves the merged record as an archived pointer.

## 10. Enquiry conversion

The **Convert** action on an enquiry links or creates the organisation and contact (with duplicate warnings), creates a lead or opportunity, assigns a responsible person and optionally schedules a follow-up. Transactional, with the enquiry row locked, and idempotent: a second attempt returns the existing records, and the button becomes "View CRM record". The enquiry is unchanged apart from New → Under review. Nothing is emailed.

## 11. Lead management

Statuses New → Contacted → Qualifying → Qualified → Converted, or Disqualified (reason required) or Archived; status history; sources; services; next follow-up date; overdue counts on the BD overview.

## 12. Opportunity management

Types, estimate and probability labelled as assumptions, expected decision and close dates, next action, services, partnership link, origin (lead, enquiry, tender), stage history, and assignment with notification.

## 13. Sales pipeline

Table with filters, plus an **accessible Kanban**: a "Move to" select and button on every card (no drag needed), polite live-region announcements, per-currency totals per stage, staff and service filters, stacked stages on mobile, and closing only from the record page. With 500 opportunities it shows the first 25 per stage by close date plus "View all N in the list". Counts and totals come from SQL.

## 14. Procurement integration

Tenders gain CRM organisation and contact fields. **Link to sales pipeline** needs a go decision and creates exactly one opportunity, which owns the commercial value, so forecasts never double-count (ADR-042). The tender's status suggests a pipeline stage, shown but never applied automatically. The end-to-end test covers tender → go → linked opportunity → proposal → submission → unsuccessful outcome.

## 15. Qualification workflows

Twelve checklist items per opportunity (requirement, technical fit, budget, decision process, timeline, commercial viability, capacity, certifications, procurement eligibility, security, partnerships, legal risk), each Met, Not met, Unknown or Not applicable with a note. The **Qualification decision** needs a stated basis and writes unmet and unknown items into the record. Nothing is decided automatically.

## 16. Activities

Calls, emails, meetings, discovery, technical consultations, procurement clarifications, proposal discussions, follow-ups, notes and partnership discussions, shown as a timeline on organisations, contacts, leads and opportunities. Confidential entries are visible only to their author and authorised staff (record-level policy).

## 17. Tasks and follow-ups

Due time with an IANA timezone (stored as an instant), priority, status, assignee and related record; complete with notes, or cancel with a reason. Reminders and overdue notifications go through the shared deadline engine. People see their own tasks unless they hold view-all or manage. The **follow-up calendar** is a month table with captions and headers and labels overdue items in text.

## 18. Communication history

Record emails, calls, letters and meetings that happened elsewhere, or **draft from a template** (fixed placeholders, verified company facts only, `[missing: …]` blocks sending). Sending is a separate permissioned step, blocked for suppressed, do-not-contact or non-consenting recipients. Attachments may only be cleared commercial document versions. In development messages stay "Queued (not delivered)" (ADR-043). Ten templates are seeded for owner review.

## 19. Partnership management

Partner organisations with types, lifecycle (Active needs evidence and an Administrator), markets, collaboration areas, services and review reminders. The Collaboration Opportunities view lists subcontracting, partnership and consortium opportunities. No partnerships are asserted anywhere.

## 20. Proposal management

Draft, in review, approved, submitted, negotiation, accepted, rejected, withdrawn or expired. Content is locked once approved. **Start a revision** creates a new version needing fresh approval, so submitted versions are never overwritten. An append-only approval history records every step. Acceptance needs written evidence and **never creates a contract**. Experience may cite only approved, published projects. Expiry runs daily.

## 21. Proposal PDF generation

All 16 specified sections, in order and numbered automatically. Company facts come only from verified settings, and blockers are listed when missing. Draft previews are watermarked; approval stores an immutable PDF version (SHA-256) in Commercial Documents. Uses the isolated Dompdf renderer (ADR-031). It is not PDF/UA (untagged), and isn't claimed to be.

**Visual QA** (§46): six required samples plus drafts and a stress case, checked with `pdf-qa.py` and **inspected page by page**. Inspection found and fixed four defects: an orphaned heading at a page foot (headings now stay with their text); a contact panel stranded on its own page (now two compact lines); labels splitting from their values at line ends; and a long title overlapping the logo in the running header (now truncated). All nine PDFs pass A4, embedded-font, page-numbering, clipping, overlap, watermark and selectable-text checks, with no near-empty pages.

## 22. Quotation management

Lines with unit (fixed, hour, day, month, milestone, item), quantity, price, discount and approved tax rate; live totals preview; pricing models (fixed, hourly, daily, monthly retainer, milestone); review → approve (immutable version and PDF) → issue → accepted or rejected; revise; expiry.

## 23. Financial calculation verification

Decimal (brick/math), per-line half-up rounding to the currency's minor unit, totals as the sum of rounded lines, tax only from approved rates, and no cross-currency sums (ADR-044). Checked by unit tests and by hand on the sample PDFs: 6 × 675.00 − 12.5% = 3,543.75; subtotal 42,900.02 − discounts 506.25 = 42,393.77; retainer 12 × 2,950 + 4 × 1,200 = 40,200.00; and a unit price entered as 33.335 is stored at currency precision (33.34), so 3 × 33.34 = 100.02. Dashboard: weighted 85,000 × 30% = 25,500.

## 24. Contract register

Types, agreed value and currency, dates, renewal, notice period, review date, milestones, responsible person and links to the proposal, quotation and opportunity. Lifecycle: draft → awaiting signature → **executed** (evidence required; an optional signed PDF must be cleared first; terms are locked afterwards) → active → completed or terminated → archived; expiry is automatic. Reminders cover start, renewal, expiry, the notice deadline (end date minus notice period), review and milestones. The platform never signs anything.

## 25. Commercial documents

Private disk, PDF only (decided from the bytes, 20 MB), immutable versions, scanner or quarantine with recorded security review, confidential flag, retention review date, and audited, permission-checked downloads. Approved proposal and quotation PDFs are filed automatically.

**Defect found by the full test run and fixed:** approving a proposal failed at random with "active content (/JS)". The PDF structure check scanned raw bytes, compressed streams included, case-insensitively, so a generated PDF could spell `/JS` or `/js` by chance. PDF names are now matched case-sensitively, which also reduces false positives on uploads. PDFs the platform renders itself (commercial and capability statements) get structural checks only, because the renderer has JavaScript disabled. Uploads keep the strict scan. Regression tests cover both cases.

## 26. Revenue forecasting

Per currency: open estimates, the qualified, submitted and negotiation stages, weighted pipeline (estimate × assumed probability), weighted value by expected closing month, and confirmed contract value (executed, active or completed). It counts, and reports, opportunities without an estimate or probability instead of treating them as zero. Invoiced revenue and cash are explicitly not tracked. Requires financial access.

## 27. Business development reporting

Pipeline Performance (stage distribution, ageing, won and lost with the win rate, loss reasons, follow-up completion), Lead Sources (by source with conversion rate), Proposal Performance (events, acceptance rate, tenders and partnerships by status) and Revenue Forecasts. Each has period and staff filters and a definitions panel. Rates with no denominator show "Not available", never 0%. CSV export needs permission, is audited and formula-safe.

## 28. Global search

Organisations, contacts, enquiries, leads, opportunities, tenders, proposals, quotations, contracts, tasks and published content, each using the resource's scoped query, so record-level rules apply (own tasks, confidential documents). Tests: a Content Manager finds no CRM records, and a user with own-task access doesn't find colleagues' tasks. It uses PostgreSQL `ILIKE`; trigram indexes are deferred because they need an extension on the shared server (owner approval).

## 29. Notifications

Filament database notifications (bell, polled every 60 s) with dedupe keys, 15 types (new enquiry, assignments, tasks due and overdue, approvals needed, proposals and contracts expiring, renewals and notice deadlines, partnership reviews…), per-user preferences (in-app on, email off by default), and email copies only to the user's own address, containing a link and no record contents. Old notifications are pruned.

## 30. Roles and permissions

About 45 permissions in the `crm.*`, `commercial.*`, `partnerships.*`, `reports.*` and `approvals.*` families. Preparing and approving are separate permissions: BD Managers prepare and submit, while Administrators approve, execute contracts, approve tax rates, merge and erase. Procurement Managers get the CRM records a tender needs. Content, Marketing and Viewer roles get none. Matrix in [ACCESS_CONTROL.md](docs/security/ACCESS_CONTROL.md) and [COMMERCIAL_APPROVAL_MATRIX.md](docs/business/COMMERCIAL_APPROVAL_MATRIX.md).

## 31. Security improvements

File-scanning interface and quarantine; four-eyes policies; private, audited commercial files; no public CRM routes (tested); scoped global search; formula-safe exports; no automatic emails; suppression checks; decimal money; audit of transitions, approvals, exports, downloads, merges, privacy actions and policy changes. The openspout advisory (XLSX reader DoS, published today, pulled in by Filament) was resolved by a patch update to 4.33.3. The 4 moderate pnpm advisories are dev-only (`minimatch` via ESLint). See SECURITY_BASELINE.md and THREAT_MODEL.md.

## 32. Data protection

Source and purpose are recorded for every contact; marketing needs consent; opt-outs survive erasure (HMAC suppression); export and erasure for subject rights; legal hold; audit redaction of personal fields; and no CRM data on the public site or API. **Retention periods and the privacy-notice wording for CRM use are owner decisions** and are not assumed.

## 33. Accessibility

The Kanban works without drag and drop (labelled controls, live-region announcements), the calendar and reports are semantic tables with captions and header scopes, status is shown in text as well as colour, overdue items are labelled, preference checkboxes have associated labels, and the mobile layouts were captured. Public site: axe passes on all Playwright-checked pages.

## 34. Performance

Admin timings with **500 extra opportunities, 500 organisations, 1,000 tasks and 500 activities** (`crm:fixtures --volume=500`), median of 5 warm loads on `php artisan serve` (single-threaded): most screens load in about 0.8–1.2 s with server response 0.5–0.8 s; reports about 1.0–1.1 s. The pipeline board was the outlier at 4.5 s (it rendered every card) and is now 2.3 s after capping cards per stage and moving counts and totals into SQL. The dashboard reaches network idle in about 3 s because its widgets load lazily, one after another, on the single-threaded dev server. These are local figures, not production numbers. Evidence: `docs/screenshots/sprint-5/admin-performance*.json`. Public mobile Lighthouse: §2 (3.7).

## 35. Automated testing

| Suite | Result |
|---|---|
| Backend Pest (full) | **449 passed, 0 failed** (24 min) |
| — Sprint 5 tests | 117 tests in 13 files (CRM, commercial, admin screens and actions, global search, fixtures, end-to-end workflow, file scanning, approval separation) |
| Larastan (whole app) | 0 errors |
| Pint | passes |
| Vitest | 45/45 (includes revalidation route and not-found-vs-outage) |
| TypeScript, ESLint | clean |
| Next.js production build | OK |
| Playwright (production build, revalidation wired, 2 workers) | **201 passed, 0 failed**, 30 skipped (by design: desktop-only or mobile-only checks) |
| composer audit / pnpm audit (prod) | clean / clean (4 moderate dev-only) |
| gitleaks | 0 findings in committable files |

Notes: run Playwright against `next dev` only for UI checks; caching behaviour needs a production build (LOCAL_DEVELOPMENT.md). With more than two workers, `php artisan serve` times out under the extra API load, which used to produce cached 404s and now produces uncached errors.

## 36. End-to-end workflow verification

`tests/Feature/Crm/EndToEndWorkflowTest.php` runs both §44 flows through the real services: **website enquiry → review → organisation and contact → lead qualification → opportunity → discovery activity → follow-up task → proposal → approval → quotation → submission recorded → negotiation → contract execution recorded → closed won → dashboard updated** (asserting GBP 38,000.00 contracted and no CRM email sent), and **tender → organisation and contact → qualification → go decision → linked opportunity → proposal → tender submission recorded → unsuccessful outcome recorded**. `crm:fixtures` produces the same states for review in the admin (§45), and its removal is tested.

## 37. Screenshots and PDF samples

`docs/screenshots/sprint-5/`: **39 desktop admin screenshots** (every §51 item, including the empty dashboard captured before any fixtures existed, the dashboard with fixtures, navigation, global search, notification centre and preferences, the enquiry conversion modal, both pipeline views, opportunity detail, qualification, activity timeline, tasks, calendar, proposal list, editor, approval, version and approval history, quotation editor, contract register and detail, commercial documents and versions, tax rates, the linked tender and its qualification, partner organisation, collaboration opportunities, the four reports and approval policies), **6 mobile admin layouts**, and **9 sample PDFs** with 16 page images (`pdfs/`, `pdfs/pages/`, `qa-report.json`). Proposal and quotation "PDF preview" are shown by those page images, because headless Chromium does not render PDFs. MFA secrets are masked, and no credentials or real data appear.

## 38. Known issues

1. **First-hit soft 404 and streamed redirects** on dynamic public URLs (Next.js 16 with Cache Components): the very first request for a never-seen path can return 200 with the not-found page and `noindex`, or a client-side redirect; later requests return a real 404 or 308. Owner decision: Proxy-level slug check.
2. No malware scanner (production blocker).
3. Docker, Redis, MinIO, Mailpit and containerised workers are unverified on this machine.
4. Global search has no trigram index (needs `pg_trgm`, owner approval).
5. PDFs are untagged (not PDF/UA).
6. Mobile Lighthouse home LCP is about 3.2 s under simulated throttling, unchanged; field data is needed.
7. A `next start --port 3100` process for this project, started at 08:00, was found running. It was left untouched, and testing used port 3200.

## 39. Deferred functionality

Inbox or calendar sync, bulk email and marketing campaigns, e-signature, invoicing and payments, multi-currency conversion, a Proxy hard-404 check, trigram search, PDF/UA output, a stage-probability model, and automated retention purges (pending owner retention decisions).

## 40. Outstanding owner decisions

See [docs/business/CRM_OWNER_ACTIONS.md](docs/business/CRM_OWNER_ACTIONS.md) (14 items). The most important: verify company facts; confirm tax registration; approval thresholds and a second approver for four-eyes; CRM retention periods and privacy-notice wording; SES and authorised test recipients; a production malware scanner; the first-hit 404 approach; and approval to **commit Sprint 5**.

## 41. Sprint 6 readiness

The CRM and commercial foundations, shared deadline and notification engines, and reporting definitions are in place for Sprint 6. Before production: the scanner, SES, Linux/Compose validation, owner decisions above, and removal of all development fixtures (`crm:fixtures --remove`, `procurement:fixtures --remove`). Work stops here until you approve the commit and ask for Sprint 6.
