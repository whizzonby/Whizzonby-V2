# Sprint 3 Implementation Report

**Scope:** engineering portfolio, case studies, products, industry pages, evidence and approval workflow, secure previews, plus Sprint 2 remediation.
**Dates:** 16 December 2026. **Environment:** local only (Windows 10, Herd PHP 8.3, native PostgreSQL 18, Node 24). **Nothing was deployed, and the live whizzonby.com was not touched.**

**Status key:** ✅ implemented and verified · 🟡 implemented, not fully verified · 🟠 partial · ⏭ deferred · ⛔ blocked (needs owner action or approval)

---

## 1. Executive summary

The portfolio platform is built and tested end to end: projects, case studies, products and technologies, each with an independent publication workflow (`Draft → In Review → Approved → Published`, plus Archived), private evidence, approval fingerprints that reset on any material change, expiring draft previews, and a public API and website that expose only approved, published content. The seven industry pages are live with capability-oriented copy.

**The public portfolio is not launched, and that is correct.** All seven candidate projects exist only as **private drafts**: none has owner verification, evidence or publication permission yet, so the system refuses to approve them. Our Work, Case Studies and Products therefore return 404 and stay out of navigation and the sitemap until something is approved. Per the spec (§47), the portfolio functionality is **implemented and tested with clearly labelled development fixtures**, and **public portfolio content is blocked pending verification**. The [Portfolio Approval Register](docs/content/PORTFOLIO_APPROVAL_REGISTER.md) tells you exactly what each project needs.

| Area | Result |
|---|---|
| Backend tests | ✅ **205/205** Pest (811 assertions); Larastan level 5: 0 errors; Pint clean; Composer audit: no advisories |
| Frontend tests | ✅ Vitest **39/39**; Playwright **138 passed, 0 failed** (16 skipped by design: device-scoped); typecheck, lint clean; `pnpm audit --prod`: no known vulnerabilities |
| Accessibility | ✅ axe (WCAG 2.2 A/AA): 0 violations on every public, industry, portfolio and preview page tested; Lighthouse Accessibility 100 everywhere. 🟡 Manual screen-reader test still not done (§19) |
| Lighthouse (lab) | Desktop 99–100 everywhere. Mobile (simulated) **90–93** on all release pages (Sprint 2: 89–92). ❌ **Mobile LCP target (2.5 s) still not met** under simulated throttling (3.1–3.5 s); see §20 |
| Production build | ✅ Succeeds (44 routes). It initially **failed** in Sprint 3 (preview route); found and fixed |
| No fabricated claims | ✅ Nothing about any candidate project is public; industry pages state capabilities, not experience |
| Owner actions | ⛔ Project verification and permissions; PostgreSQL hardening (procedure ready); Docker virtualisation |

## 2. Sprint 2 remediation results (§3)

| Item | Status | Detail |
|---|---|---|
| 3.1 Version control | ✅ | Pattern scan of all 218 files for secrets (keys, tokens, passwords, JWTs, private keys): none beyond the documented allowlisted placeholders. Sprint 2 committed locally as **`99f0c0e`** with your approval. Nothing pushed. **Sprint 3 is not committed** (awaiting approval). |
| 3.2 PostgreSQL | ⛔ procedure ready | Read-only inspection: listening on all interfaces; `trust` on every local connection (including replication); `password_encryption` is already SCRAM. **Important finding:** the server also hosts other projects' databases (`fraud_db`, `hrms`, `test_hrms`, `queue_db`, `queue_dev`) and roles (`postgres`, `queue_user`). Switching to passwords blindly would break those apps. A safe procedure covers backups, setting role passwords first, updating app credentials, `localhost` + SCRAM, restart, verification and rollback: [docs/deployment/POSTGRESQL_HARDENING.md](docs/deployment/POSTGRESQL_HARDENING.md). Not applied (machine-wide change). |
| 3.3 Docker and Redis | ⛔ | Docker Desktop still can't start (Windows virtualisation not enabled; same fix as Sprint 2). The Compose stack, Redis, Mailpit, MinIO and the scheduler container are **not verified**. Native development continued. |
| 3.4 Mobile performance | 🟠 | Measured before changing anything; root cause found; three optimisations made; results improved but the 2.5 s target is not met under Lighthouse's default simulated mode (§20). |
| 3.5 Accessibility | 🟡 | NVDA is not installed. Windows Narrator is, but a manual screen-reader review needs a person listening, which I can't do. Automated coverage was extended, and accessibility-tree snapshots of key pages were saved as a partial substitute (§19). |

## 3. Architecture changes

- New **Portfolio** module (`app/Modules/Portfolio`): a `PortfolioRecord` base model (workflow + soft deletes) for `Project`, `CaseStudy` and `Product`; `ProjectMedia`, `ProjectEvidence`, `Technology`, `Industry`, `ContentApproval`, `PreviewToken`; services `PublicationWorkflow`, `PublicPortfolio` (single cached public snapshot), `PortfolioPresenter` (allowlisted arrays), `PortfolioPreview`, `ExternalUrl`; command `portfolio:fixtures`.
- Content module: `SvgSanitizer`; `MediaUploader` accepts sanitised SVG; `media_assets.is_fixture`.
- HTTP: `PortfolioController` (9 endpoints), portfolio media access in `MediaController`, token-gated `/media/preview/...`, admin-only `/admin/media-preview/{uuid}`.
- Frontend: `lib/portfolio-data.ts`, `components/portfolio/*`, 9 new routes, contextual enquiries, `content` route status.
- Decisions: **ADR-021 to ADR-029** (fingerprinted approval; one workflow service; single snapshot; canonical routes; preview tokens; SVG sanitisation; revalidation never blocks saves; performance measurement; static metadata).

## 4. Database changes

Migration `2026_12_16_000100_create_portfolio_tables` (tested: migrate, rollback, migrate): `technologies`, `industries`, `industry_service`, `projects`, `project_service`, `project_industry`, `project_technology`, `project_media`, `project_evidence`, `case_studies` (one per project), `products`, `content_approvals` (append-only), `preview_tokens` (hashed), `media_assets.is_fixture`, and enquiry context FKs. Explicit delete policies (restrict, cascade, null) and publication indexes throughout. ER diagram and table notes: [DATABASE_ARCHITECTURE.md](docs/architecture/DATABASE_ARCHITECTURE.md).

## 5. Project management implementation ✅

Portfolio → Projects: list with search and filters (classification, implementation, publication, featured); a form with **Public claims**, **Services, industries & technology** and **Verification record (internal)** tabs; relation managers for **Images, screenshots and diagrams**, **Evidence (private)** and **Publication history**; workflow actions (Preview, Submit, Approve, Publish, plus Return, Unpublish, Archive, Restore). Six classifications and eight implementation statuses, independent of the five publication states.

## 6. Evidence and verification workflow ✅

Every project carries a private verification record (ownership, engineering contribution, third-party components, deployment details, three permissions, internal notes) and evidence items (10 types, optional private file, **verified by / on**). Approval is refused (server-side) unless:
- the approved summary, overview, role and verification record are complete;
- publish permission is confirmed;
- at least one technology is linked;
- **at least one evidence item is verified**;
- any named client has disclosure permission;
- technology adaptations record their third-party components and a public attribution note;
- permitted images have screenshot permission and are not fixtures.

Evidence is visible only with `portfolio.evidence` (Administrators, Super Administrators and Business Development), never in any API, and its references are redacted from the audit log.

## 7. Publication safeguards ✅

- `publication_status` changes only through `PublicationWorkflow`. Direct saves are refused even for Super Administrators; workflow columns aren't mass assignable; new records are forced to Draft.
- Separate permissions for create, update, review, **approve**, publish, archive and evidence. Content Managers can prepare and publish, but only Administrators can approve claims.
- **Approval fingerprint:** a SHA-256 of the material claims, including relationships and permitted media. A change resets the record to Draft (safely unpublishing it) and is recorded in history and the audit log. The public read model re-checks the fingerprint, so a **direct SQL edit** of a published claim hides the record (tested).
- Unpublished content excluded from lists, detail, search, facets, related content, sitemap, navigation, media and cached responses (tested per channel).
- *Chosen behaviour:* changed records are unpublished rather than keeping the last approved version live (ADR-021).

## 8. Portfolio implementation ✅ (public content ⛔ blocked pending verification)

`/our-work`: an editorial hero (no stock photography as "evidence"); up to three featured projects in large alternating layouts (a balanced two-column layout when there's no approved image, with no placeholders); a filterable directory (service, industry, project type, technology, status, plus title/summary search) as a plain GET form with shareable URLs. Filters are hidden when they couldn't narrow the list; there's an empty-result message and pagination. Filtered URLs keep the canonical `/our-work` and get `X-Robots-Tag: noindex, follow`. `/our-work/{slug}` shows a project overview, or **308-redirects** to its case study (canonical). With nothing published, the page 404s and is dropped from navigation and the sitemap.

## 9. Case study implementation ✅

`/case-studies` (featured layout and entries with challenge and approach excerpts) and `/case-studies/{slug}`: a 15-section technical template (hero, facts, overview, challenge, **objectives labelled as intentions**, solution, architecture, why these technologies, considerations with **"Proposed, not yet implemented"** labels, screenshots, optional typed sections, status, outcomes, related services, related work, contextual CTA). Article JSON-LD without invented metrics.

## 10. Product implementation ✅

`/products` and `/products/{slug}`: what the product does, the problem, audience, verified features, platforms, availability (including "Research only (not available)"), engineering highlights linking to the case study, and **links only when marked verified** (App Store and Google Play links must be on the official hosts). SoftwareApplication JSON-LD with **no ratings, prices or download counts**.

## 11. Industry pages ✅

`/industries` plus seven sector pages, seeded as editable proposed copy with the full 11-part template (hero, introduction, challenges, opportunities, potential solutions, relevant services, security and data protection, delivery approach, related published projects, FAQs, sector CTA). Each page explicitly disclaims the sector's typical certifications (government frameworks, UN partnerships, PCI DSS and licences, school contracts, NHS/HIPAA/clinical validation, sales guarantees, operating a fleet).
🟠 **Photography:** sector-specific photos were planned, but Unsplash now blocks automated access with a browser check (not bypassed). Pages use the existing licensed photo set; an admin can set a licensed sector photo per page (outstanding input, §26).

## 12. Media and architecture diagrams ✅

- Project images are attached from the media library with kind (desktop, mobile, diagram, logo, photo), caption, cover flag and per-image **publication permission**, and stay private until the project is published.
- **SVG diagrams** are rebuilt by an allowlist sanitiser (no scripts, handlers, `foreignObject`, external references, DOCTYPE or entities; XXE-safe), served with a sandbox CSP and rendered via `<img>`.
- Diagrams need a title and a text description (shown in an expandable panel linked by `aria-describedby`) and can carry a version.
- An accessible lightbox gallery (focus trap, arrow keys, Escape, focus return; a focus-return bug was found by E2E and fixed).
- **Fixtures** are labelled "DEVELOPMENT FIXTURE: NOT A REAL SCREENSHOT" and can never be made public.

## 13. Homepage integration ✅

"Technology in practice" (§4) renders up to three featured **published** projects and is absent while there are none (as now). The sector list links to the industry pages. The header gains an **Industries** menu (seven sectors) and **Our Work** (Our work, Case studies, Products), the latter shown automatically once content exists; the footer gains Industries and Our work. Service pages show a "Related work" section only when approved projects exist.

## 14. Enquiry context integration ✅

`/contact?service=&project=&case_study=&product=&industry=`: the form shows "Your enquiry relates to …" for references that resolve to **published** content. Slugs are re-validated by the API, and unpublished or unknown references are dropped (the enquiry still goes through). Context is stored as foreign keys and shown in the admin enquiry view ("Came from") and in the team notification email (text and HTML). Anti-spam, retention and erasure are unchanged. Every portfolio, industry and product CTA carries its context.

## 15. Administration improvements ✅

New **Portfolio** group: Projects, Case Studies, Products, Technologies. **Website Management → Industries** is new. Other additions:
- Workflow header actions, with blockers explained in the approve dialog.
- "Preview portfolio layout".
- Publication history.
- Admin-only thumbnails for private and fixture images (the media library now shows thumbnails for private images too).
- SVG accepted in the media library.

Permissions: 10 new (`portfolio.*`, `industries.*`), with the role matrix in [ACCESS_CONTROL.md](docs/security/ACCESS_CONTROL.md). The role × route test matrix covers all 14 admin routes.

## 16. API endpoints

New in `/api/v1` (OpenAPI 1.2.0):
- `GET /projects` (validated filters, search, featured, pagination, `meta.facets`) and `GET /projects/{slug}`
- `GET /case-studies` and `GET /case-studies/{slug}`
- `GET /products` and `GET /products/{slug}`
- `GET /industries` and `GET /industries/{slug}`
- `GET /preview/{token}` (internal token only, `no-store`, `noindex`)

`POST /enquiries` gains five optional `context_*` fields. The sitemap API now includes portfolio and industry pages, and landing pages only when they're non-empty.

## 17. SEO implementation ✅

- Unique titles and descriptions, canonical URLs, Open Graph and breadcrumbs on all new pages.
- JSON-LD: CreativeWork (project), Article (case study), SoftwareApplication (product, nothing invented), FAQPage (industries), BreadcrumbList.
- Canonical strategy: case study over project; filtered URLs noindex. Empty sections are excluded from the sitemap.
- Previews: `noindex, nofollow, noarchive`, no Open Graph, robots Disallow.
- **Bug found and fixed:** `/our-work` metadata depended on `searchParams`, which Next.js 16 streams into `<body>`, even for Googlebot. It's now static, with header-based noindex (ADR-029); Lighthouse SEO went from 92 to 100.

## 18. Security improvements

See [SECURITY_BASELINE.md](docs/security/SECURITY_BASELINE.md) (Sprint 3 controls table) and [THREAT_MODEL.md](docs/security/THREAT_MODEL.md). Headlines:
- Server-side workflow authorisation and the fingerprint bypass protection.
- Private evidence; explicit field allowlisting.
- Single-snapshot visibility with cache invalidation.
- Hashed, expiring, record-bound preview tokens that only the web server can redeem, and that stop working when the issuer is deactivated.
- An SVG sanitiser; https-only, host-pinned external URLs.
- Rich text sanitised on every new field; context references validated.
- A robustness fix: frontend revalidation can no longer make an admin save fail. Previously the tests silently depended on a running dev server.

## 19. Accessibility results

| Check | Result |
|---|---|
| axe (WCAG 2.2 A/AA): all Sprint 2 pages + industries (4) + Our Work, case study, product directories and details, contextual enquiry, draft preview | ✅ 0 violations |
| Filters: labelled GET form, `role=search`, result count with `aria-live`, works without JavaScript | ✅ |
| Gallery: real buttons, visible captions, dialog with focus trap, Escape, focus return, arrow keys, live position | ✅ (focus-return bug found by E2E and fixed) |
| Status never by colour alone (icon + text + screen-reader prefix) | ✅ unit and E2E tests |
| Diagram text descriptions; meaningful link names ("Read the case study: X") | ✅ |
| Reflow at 320 px on portfolio pages | ✅ (a 6 px overflow from long filter options was found and fixed) |
| Mobile menu still a focus-trapped dialog, Escape returns focus (now lazily loaded) | ✅ E2E |
| Accessibility-tree snapshots (case study, Our Work, industry) | ✅ saved in `docs/screenshots/sprint-3/testing/aria-snapshot-*.yaml`: a structural check, **not** a screen-reader test |
| **Manual screen-reader testing** | 🟡 **Not performed** (NVDA not installed; Narrator needs a human listener). Still required before the accessibility statement is published |

## 20. Mobile performance comparison

**Conditions:** Lighthouse 12, headless Chromium 1259, local production build (standalone) on `localhost:3100`, API on the same laptop (with a Laravel dev server and queue worker running), three runs per page with the median reported. Two mobile modes:
- **Simulated** (Lighthouse default, Lantern): comparable with Sprint 2.
- **Applied** (`--throttling-method=devtools`): real throttling at 150 ms RTT, ~1.6 Mbps and 4× CPU, measured.

These are **lab results on a developer laptop, not field data**. INP can only be measured in the field.

**Investigation (measured before any change):**
- The hero image is 14–24 KB of AVIF and loads in 100–180 ms; it is not the bottleneck.
- Under simulation, ~2.8–3.0 s of LCP is "render delay". But in every run **the observed LCP equals the first paint** (0.4–0.9 s unthrottled). Lantern charges the ~230–250 KB of JavaScript (React/Next runtime ~120 KB, Radix navigation and dialog, a toast library) to the LCP, even though the hero paints first.
- Under applied throttling, **first paint itself was late (3.5–4.1 s)**. The waterfall showed both preloaded web fonts (73 KB, High priority) starting ahead of the render-blocking stylesheet and competing with it and the hero for the 1.6 Mbps link, followed by JS execution (TBT ~1.2 s).

**Changes:** web fonts no longer preloaded (`display: swap` with metric-matched fallbacks, so CLS stays 0); the toast and tooltip providers moved off the public layout; the mobile menu's dialog and accordion load on demand. No content was removed and no image quality was lowered.

| Page (mobile, median) | Sprint 2 simulated | Sprint 3 baseline (simulated) | **Sprint 3 final (simulated)** | Sprint 3 baseline (applied) | **Sprint 3 final (applied)** |
|---|---|---|---|---|---|
| Home | 90 / LCP 3.6 s | 89 / 3.46 s | **92 / 3.15 s** | 57 / 3.68 s | **71 / 2.95 s** |
| About | 92 / 3.3 s | — | **93 / 3.13 s** | — | **76 / 2.69 s** |
| Services | 91 / 3.5 s | — | **90 / 3.34 s** | — | 58 / 3.57 s |
| Cloud & DevOps | 89 / 3.7 s | 86 / 3.60 s | **90 / 3.34 s** | 50 / 4.13 s | 57 / 3.59 s (2.47 s in the intermediate run) |
| Contact | 92 / 3.3 s | — | **90 / 3.49 s** | — | **73 / 2.78 s** |
| Industries | — | — | **90 / 3.19 s** | — | 69 / 3.06 s |
| Financial Services | — | 77 / 3.66 s | **90 / 3.35 s** | 58 / 3.50 s | **79 / 2.47 s** |

All rows: Accessibility 100, Best Practices 100, SEO 100, CLS ≤ 0.023. **Desktop:** 100/100/100/100, LCP 0.64–0.74 s on every page tested.
**Portfolio pages (fixture-backed, mobile simulated):** Our Work 91 (LCP 2.60 s), Case Studies 93, case study 92, Products 93, product 93; desktop 100.

**Against targets:**
- ✅ Simulated performance is 90+ on every release page.
- ✅ Accessibility, SEO and CLS targets are met everywhere.
- ❌ Mobile LCP is above 2.5 s under simulation on every release page (3.1–3.5 s).
- 🟠 Under applied throttling it meets 2.5 s only on some runs and pages.
- Applied results are **noisy on this machine** (e.g. Cloud & DevOps 2.47 s in one run, 3.59 s in the final run), because other processes compete for the CPU.

**Remaining cause:** main-thread JavaScript, mainly the React and Next.js runtime plus Radix navigation, on a 4× slowed CPU. Next steps:
- Lazy-hydrate the desktop mega menu on small screens.
- Re-measure on a quiet machine or CI runner, and in the field with real-user monitoring.

A CDN alone is not assumed to fix this.

Reports and summaries: `docs/screenshots/sprint-3/lighthouse/` (`baseline/`, `step1/`, `step2/`, `applied/`, `final/`, `final-fixtures/`).

## 21. Automated test results

| Suite | Result | Evidence (`docs/screenshots/sprint-3/testing/`) |
|---|---|---|
| Pest | ✅ 205 passed, 811 assertions (Sprint 2: 129) | `backend-pest.txt` |
| Larastan level 5 | ✅ 0 errors | `backend-larastan.txt` |
| Pint | ✅ pass | `backend-pint.txt` |
| Composer audit | ✅ no advisories | `backend-composer-audit.txt` |
| Vitest | ✅ 39 passed | `web-vitest.txt` |
| Playwright + axe | ✅ 138 passed, 0 failed, 16 skipped (device-scoped) | `web-playwright-e2e.txt` |
| pnpm audit (prod) | ✅ no known vulnerabilities | `web-pnpm-audit.txt` |
| TypeScript, ESLint | ✅ clean | — |
| Production build | ✅ 44 routes | — |

New backend tests cover:
- project creation and classification; workflow permissions per role; approval conditions (evidence, permissions, client names, adaptations, fixtures);
- approval reset for fields, relationships and media, plus a **direct-SQL bypass**;
- case studies and products; unpublished exclusion (list, detail, search, facets, related content, sitemap, cache);
- field allowlisting; filtering, search, pagination and validation; canonical routes; industries; media access;
- previews (internal token, expiry, guessed tokens, deactivated issuer, media scoping);
- enquiry context; SVG sanitisation (scripts, XXE, external references);
- admin pages and actions, evidence visibility per role, audit redaction, cache invalidation and its resilience, and the role × route matrix.

**Test-integrity notes:**
- CI now publishes the fixtures before E2E.
- Assertion timeouts were raised **for local dev-server runs only** (on-demand compilation); CI keeps 5 s.
- One mobile-menu test was flaky once under load (passed on re-run).
- No test was disabled.

## 22. Actual screenshots

`docs/screenshots/sprint-3/` contains real Playwright captures from the production build (public pages) and the admin panel.
- **Public pages** show **clearly labelled `[DEV FIXTURE]` records**: they are not real project evidence, and they've since been removed from the dev database.
- **Previews** show the real private draft candidates with labelled placeholder images.
- No credentials or personal data appear; MFA secrets are masked; workflow modals were opened and cancelled, with no changes to real candidates.

| Group | Files |
|---|---|
| Desktop (15) | updated homepage; Our Work; portfolio filtering; case-study directory; case study; architecture diagram (draft preview); products; product; industries; Government, International Development, Financial Services, Transport & Logistics pages; contextual enquiry form; private preview (portfolio layout) |
| Mobile (6) | portfolio; case study; product; industry; image gallery (lightbox); filtering |
| Admin (12) | projects list; project editor; verification record; evidence; media gallery management; approval workflow (submit dialog); published workflow summary; publication history; case-study editor; product editor; industry editor; technologies |
| Testing | Lighthouse reports and summaries, test outputs, accessibility-tree snapshots |

## 23. Project verification status

All **7 candidates are private Drafts**; none is approvable yet. Details per project: [PORTFOLIO_APPROVAL_REGISTER.md](docs/content/PORTFOLIO_APPROVAL_REGISTER.md).

| Project | Evidence found locally | Blocking question |
|---|---|---|
| WhizzIQ | v2 spec only | v1 evidence; ownership |
| Udo Wedding | Full monorepo; "live on Google Play" claimed in its docs | **Who owns Udo? Is it client work?** |
| Remorant | Python ML repository (27 commits) | Dataset licence; confirmation; no "production-grade" claims |
| WhizzOnBy Mobility | Purchased **OvoRide** script | **What did Whizzonby build?** Licence permits presentation? |
| Cloud Infrastructure | None | Everything |
| VPS Deployment Kit | Repo + 4 reports | Live validation; version 0.4.0 vs 0.5.0 |
| Sentriq AI | None | Everything |

## 24. Known issues

1. **Mobile LCP above 2.5 s** in simulated lab conditions (§20).
2. **Invalid preview tokens return HTTP 200** showing the 404 page. Next.js streams the page before the token check can set the status. No data is exposed, and the page is noindex and no-store.
3. **PostgreSQL `trust` authentication** (⛔ owner; procedure ready).
4. **Docker unavailable** (⛔ owner).
5. **Manual screen-reader test not done.**
6. **Sector photography not sourced** (Unsplash blocks automated access).
7. Lighthouse results under applied throttling vary widely on this machine.
8. Filament's bundled Inter stylesheet request (`/fonts/filament/filament/interindex.css`) returns 404 on the admin login page, so the admin falls back to the system font. Cosmetic; found during diagnosis and not investigated.
9. The development server needs several GB of free memory alongside the API, the queue worker and Playwright. The system stopped the servers once for low memory during this sprint.

## 25. Deferred functionality

- Procurement resource centre, supplier document library and capability-statement PDF generator (Sprint 4). The structured fields they will reuse exist now.
- Preserving the last approved version while a revision is reviewed (currently unpublished instead).
- Mermaid rendering in the pipeline (diagrams are rendered offline and uploaded).
- Lazy hydration of the desktop navigation; real-user performance monitoring.
- CRM, newsletter, analytics (later sprints, per the roadmap).

## 26. Outstanding owner decisions

1. **Verify each candidate project** using the approval register: ownership, contribution, evidence, permissions, real screenshots and approved descriptions. Especially **Udo** (ownership/client) and **Mobility** (vendor code).
2. Approve **committing Sprint 3** locally (and say whether a private remote is wanted).
3. Run, or authorise, the **PostgreSQL hardening** procedure (other projects share the server).
4. Enable Windows virtualisation for **Docker** (an elevated `wsl.exe --install --no-distribution`, then reboot).
5. Supply licensed **sector photography** (or approve a source) for the seven industry pages.
6. Review the **industry page copy** (proposed, capability-oriented).
7. Carried over from Sprint 2: verified company facts, the enquiry notification inbox, the security contact, legal review of notices, and redirect confirmations.

## 27. Sprint 4 readiness

**Ready:**
- An approval workflow, evidence store and permission model that Procurement documents can reuse (same pattern: private by default, explicit publication).
- Structured, approved project data (classification, summary, capabilities, technologies, status, outcomes, permitted images) for capability statements and tender responses.
- A media pipeline with private storage and token-gated access.
- Tests and fixtures harness.

**Before Sprint 4:**
- Ideally at least one project verified and published, so procurement materials have real content.
- A decision on the Sprint 3 commit.
- The PostgreSQL and Docker owner actions.

**Sprint 4 has not been started.** Awaiting your instructions.
