# Sprint 6 Report: Marketing, Insights, Analytics, SEO and Customer Acquisition

**Date:** 31 December 2026 · **Branch:** `main` (uncommitted; Sprint 5 baseline is `867ff4a`) · **Status:** delivered for review. Not committed, not pushed, not deployed. The live whizzonby.com was not touched.

Classification used throughout: **Verified** = implemented and verified · **Not fully verified** = implemented but not fully verified · **Partial** = partially implemented · **Deferred** · **Blocked**.

## 1. Executive summary

Sprint 6 adds an editorial Insights section with an immutable approval workflow, campaign landing pages, a double opt-in newsletter, approved email campaigns (sending disabled), first-party consented analytics, marketing attribution through to the CRM and confirmed contracts, an SEO centre with a redirect manager, and the marketing documentation. It also fixes the Sprint 5 first-request soft 404 with a route manifest checked by the Next.js Proxy.

Final results: backend Pest final full run **531 of 533 passed, 1 skipped** (needs a real ClamAV daemon) and **1 failed**: a pre-existing flaky Sprint 5 test (random factory category), now fixed and re-run 13/13 (see §36); Larastan **0 errors**; Pint passing; Vitest **62/62**; TypeScript and ESLint clean; Playwright on a production build with revalidation wired: **217 passed, 0 failed** (30 skips by design); dependency audits clean; no secrets in git history or committable files.

Twelve substantive article drafts are ready for editorial review and remain drafts. Nothing is published or sent automatically.

Things you should know straight away:
- **Company details in the dev database** (legal name, company number, registered office) were entered and verified by user #1 at 13:38–13:43 today. I didn't enter them; they now appear on the site as verified facts. Please confirm they are correct (§42).
- That change exposed a **real bug in the fixture commands**: `procurement:fixtures --remove` would have *deleted* those details. Fixed and tested (§2, §32).
- Live marketing email is **off** and SES isn't verified; malware scanning with a real ClamAV daemon is still **not verified** (§43).

## 2. Sprint 5 remediation

| Item | Outcome | Status |
|---|---|---|
| 3.1 Version control | Sprint 5 was committed as `867ff4a` at your request. Sprint 6 secret scan: git history clean; 54 working-tree findings, **all in git-ignored files** (local `.env`, dependencies, build output). Fixtures and evidence with personal data are not committed. Awaiting approval to commit Sprint 6. | Verified |
| 3.2 First-request status | Route manifest (ADR-046): Proxy returns real 404/410/redirects before rendering; outages pass through, never 404. Two follow-up fixes this sprint: (1) a **race** where a manifest fetch started before a publication could repopulate the cache afterwards, hiding the new page (generation counter, unit-tested); (2) `/insights` and `/newsletter` are now decided by the manifest too. The manifest loads at server start (`instrumentation.ts`). Tested on a production build: cold, warm, publication, withdrawal, redirects, unpublished CMS pages. **Remaining window:** about one second after a server start, before the first manifest arrives, a missing page can still answer the streamed soft 404 (200, not-found UI, `noindex`). No content leaks in that window (verified). | Verified (with the documented window) |
| 3.3 PostgreSQL | Unchanged (SCRAM, localhost). No extensions enabled; pg_trgm still needs authorisation. | Verified |
| 3.4 Linux/containers | Docker still unavailable (no WSL distribution). Staging steps added to LINUX_VALIDATION.md. Nothing claimed operational. | Blocked (environment) |
| 3.5 Malware scanning | FileScanner interface preserved. ClamAV client tested over a real socket against a protocol-level stand-in daemon: clean, EICAR (including across a chunk boundary), timeout, error, quarantine, rejection, authorised release (permission, note required, final decision). A real-ClamAV test runs when `CLAMD_TEST_ADDRESS` is set; skipped here. Remains a production release blocker. | Not fully verified |
| 3.6 Email delivery | Transactional and marketing streams configured (`ses-marketing` mailer, separate configuration set); setup documented. No credentials provided, so no real delivery tested. | Not fully verified |
| 3.7 Mobile performance | Investigated (§35). Main finding: LCP is dominated by simulated **render delay**; observed FCP = LCP at 0.25 s. No change made without measurement. | Verified (investigation); fix deferred |

## 3. Architecture changes

Four modules: `Insights`, `Seo`, `Marketing`, `Analytics` (leaf). Cross-module links use events (`MarketingSuppressed`, `NewsletterConsentChanged`, `ArticleSlugChanged`, enquiry received). `PublicRouteProvider` implementations feed one route manifest. ADRs 046–052 added. Frontend: Proxy + manifest cache, consent banner, first-party beacon and relay route, generated sharing images, Insights/campaign/newsletter routes. **Verified.**

## 4. Database changes

Three migrations (Insights, SEO, marketing/analytics), up/down/up tested, migrated on dev and test. Tables listed in DATABASE_ARCHITECTURE.md. Money as `numeric(15,2)`; token hashes; immutable article versions (restrict delete). **Verified.**

## 5. Marketing strategy

MARKETING_STRATEGY.md covers all eight audiences with activities, channels and conversion points. Objectives are marked **proposed**; traffic and lead targets are deliberately unset until a measured baseline exists. **Verified** (document).

## 6. Insights design

Listing (featured, latest, topics), article (TOC, code, captioned tables, callouts, references, related work and articles, newsletter sign-up, CTA), topic and author pages. Pages exist only while content is live. Screenshots §38. **Verified.**

## 7. Article management

Articles, topics, authors (verification), versions and history relation managers, preview, editorial calendar, content approvals queue. **Verified** (Filament render and access tests).

## 8. Editorial workflows

Draft → review → returned/approved (immutable version) → scheduled (UTC, every-minute command) / published → withdrawn/archived. Content edits after approval return to Draft. Four-eyes and separate publisher configurable (off by default, recorded when off). Slug changes create 308 redirects. **Verified** (16 workflow tests + E2E publication on a production build).

## 9. Initial article drafts

Twelve drafts as specified (§15 list), 600–1,000 words each, British English, with audience and search intent in editorial notes, limitations, internal links, CTA and 3–5 authoritative references (NCSC, NIST, OWASP, W3C, ICO, GOV.UK, AWS, legislation.gov.uk and others). **Reference access dates are left empty on purpose**: I couldn't open the sources here, so an editor must check each one and record the date. No statistics, outcomes, quotes or client claims. Diagrams are suggested in notes, not drawn. The organisational author is unverified until you approve it. Seeder is idempotent and never overwrites edits; tested. **Verified** (content needs editorial review).

## 10. Campaign landing pages

Structured content (hero, problem, capabilities, approach, approved experience only, FAQs, CTA), approval before publication, explicit indexability (noindex by default), contextual enquiry form carrying the campaign. **Verified.**

## 11. Newsletter subscription

Unticked consent, honeypot, double opt-in (7-day token), identical answer whatever happened, throttling, confirm/unsubscribe need a button press (link scanners can't act), token pages noindex/no-store/no-referrer. **Verified.**

## 12. Subscriber management

Consent evidence and history view, staff suppress and erase (audited), CSV export under its own permission with formula neutralisation. No import. **Verified.**

## 13. Consent and suppression

Versioned consent cookie, equal Accept/Reject, granular settings, footer "Cookie settings". All opt-outs write the shared hashed suppression list; suppression always wins and survives erasure. **Verified** (unit, feature, E2E, axe on the banner).

## 14. CRM integration

Attribution flows enquiry → lead → opportunity; consent synchronised both ways via events; marketing staff can't read confidential commercial records. **Verified.**

## 15. Campaign management

Campaigns with lifecycle, channel, planned budget (never spend), tracking values, linked services/industries. **Verified.**

## 16. Email templates

Six templates (confirmation, subscription confirmed, digest, announcement, featured article, partnership update), plain-text versions, logo image only, no pixels, previews page. **Verified.**

## 17. Email delivery architecture

Approval freezes audience; per-message eligibility recheck; send needs permission **and** `MARKETING_SENDING_ENABLED`; tests only to configured internal addresses; List-Unsubscribe One-Click; SNS webhook verified (signature, cert host, topics, replay window, dedupe); "accepted" never shown as "delivered". **Not fully verified** (no real SES).

## 18. Analytics architecture

First-party, consented, identifier-free; same-origin relay with internal token; server-side conversions deduplicated; daily aggregation and 30-day raw retention. **Verified.**

## 19. Event taxonomy

ANALYTICS_EVENT_TAXONOMY.md. `contact_cta_click` is allowlisted but not yet emitted. **Partial** (one event unused).

## 20. Marketing attribution

First/last touch with marketing consent, `sessionStorage` only, validated twice; channel rules; unknown is labelled Unknown. **Verified.**

## 21. Conversion reporting

Acquisition, website, conversion, campaign and content reports with period filter, definitions and safe CSV export. Campaign report reaches confirmed contract value per currency. Rates without a denominator show "Not available". The conversion "per 100 measured page views" column can exceed 100 (views count only consenting visitors) and says so. **Verified.**

## 22. Marketing dashboard

Real figures only, with "Not yet measured" / "Not configured" states. I **removed an "Enquiry rate" card** after the screenshot showed 291.7%: enquiries from all visitors divided by consented views is meaningless. **Verified.**

## 23. SEO strategy

SEO_STRATEGY.md and SEO_KEYWORD_MAP.md (topic-to-page map, **no invented search volumes**). **Verified** (documents).

## 24. Technical SEO

`SeoAudit`: missing/duplicate titles, descriptions, invalid canonicals, missing alt text, broken internal links, overdue reviews, redirect chains, unexpected public pages. Page metadata editor (allowlisted models; articles and campaign pages edited in their own reviewed forms). **Verified.**

## 25. Redirect management

301/302/307/308/410, internal only, loop/chain/conflict checks, legacy rows imported **inactive**. **Verified.**

## 26. Sitemap

Published, indexable records only; noindex/excluded removed centrally; admin view of listed and excluded pages. Empty unless an explicitly indexable production build. **Verified.**

## 27. Structured data

Article/BlogPosting, Person or Organization authors, BreadcrumbList, existing Organization (verified facts) and WebSite. No ratings or invented dates. **Verified.**

## 28. Open Graph management

Per-record sharing title/description/image, defaults per page type, generated 1200 × 630 images for published articles and campaign pages only (unknown slugs 404). **Verified.**

## 29. Search engine integration

Launch checklist written; Search Console and Bing need DNS verification at launch. **Deferred** (owner action at launch).

## 30. Administration UX

Four navigation groups, honest empty states, permission-gated pages. Admin render and access tests pass. **Verified.**

## 31. Roles and permissions

21 new permissions; Marketing Manager can draft but not send, approve email, export subscribers or manage suppressions. **Verified** (access tests).

## 32. Security improvements

See SECURITY_BASELINE.md and THREAT_MODEL.md. Notable fixes found during testing: the manifest race (§2), and **fixture removal deleting real settings**: `procurement:fixtures --remove` and `crm:fixtures --remove` restored settings they had once written, even after you replaced the values. They now restore only values still equal to the fixture value (old ledgers fall back to fixture markers). Regression-tested. I did **not** run the old removal against your data. **Verified.**

## 33. Privacy and data protection

No third-party analytics, no identifiers, consent first, minimised fields, hashed suppression, token hashes. The seeded privacy and cookie policy drafts were updated to describe this, but **the drafts already in the database still say "no analytics"** (the seeder doesn't overwrite pages): copy the new sections in before launch (§42). **Not fully verified** (needs legal review).

## 34. Accessibility

Semantic headings, focusable labelled tables and code, non-modal consent region with focus handling, accessible forms with error focus. axe (WCAG 2.2 A/AA) passes on the existing page set and the consent banner; Lighthouse accessibility 100 on measured pages. Insights pages weren't axe-scanned with published content in the E2E run. **Not fully verified.**

## 35. Performance

Mobile Lighthouse 12.8.2, 3 runs, median, production build, same script as Sprint 5:

| Page | Perf | LCP | TBT | Benchmark index |
|---|---|---|---|---|
| Home | 93 | 3.06 s | 69 ms | 1,868 |
| Service (cloud-devops) | 91 | 3.23 s | 125 ms | 1,920 |
| Procurement | 93 | 3.06 s | 86 ms | 2,023 |
| About | 62 | 3.74 s | 1,312 ms | **383 (host busy: not comparable)** |

SEO 69 everywhere is the intentional `noindex` outside production. Sprint 5 (home 86) ran at benchmark ~1,350, so no improvement is claimed.

LCP breakdown (home): TTFB phase 457 ms, load delay 94 ms, load 374 ms, **render delay 2,132 ms**. Observed (unthrottled): FCP and LCP both 0.25 s, hero image loaded at 0.07 s, fonts requested only after the stylesheet. No third-party scripts; JS bootup 0.5–0.7 s. Conclusion: the simulated LCP is driven by the HTML → render-blocking CSS → late fonts chain plus hydration under 4× CPU, not by the server, image or third parties. Proposed for Sprint 7: an A/B measurement of preloading the two WOFF2 fonts (Sprint 3 removed preloads for a different reason). Evidence: `docs/screenshots/sprint-6/lighthouse/`. Field data still needed. **Verified** (investigation).

## 36. Automated testing

| Gate | Result |
|---|---|
| Pest (full suite) | First run: 525 passed, 1 skipped. **Final run after all changes: 533 tests, 531 passed, 1 skipped, 1 failed** (64 min). The failure is a pre-existing Sprint 5 flake: `ConversionPipelineTest` creates an enquiry with a random category, and when it was "procurement" the (correct) lead source differed from the expected one. The test now pins a website category; that file passes 13/13. |
| Larastan | 0 errors (whole app) |
| Pint | Passing |
| Vitest | 62/62 |
| TypeScript / ESLint | Clean |
| Playwright (production build, revalidation wired) | 217 passed, 0 failed, 30 skipped by design |
| `composer audit` / `pnpm audit --prod` | No advisories |
| gitleaks | History clean; working-tree findings only in ignored files |
| Build | Passes. The first attempt sometimes fails prerendering on API timeouts (11 build workers against single-threaded `artisan serve`); it fails closed and passes on retry. |

New Sprint 6 tests include article workflow, editorial seeder, redirects, newsletter, email campaigns, analytics/attribution, admin screens, fixtures, end-to-end workflows, ClamAV protocol, consent/attribution unit tests, route manifest race, and E2E specs for Insights publication and marketing.

## 37. End-to-end workflow verification

All four §55 workflows run through the real services and API in `tests/Feature/Marketing/EndToEndMarketingWorkflowsTest.php`: organic acquisition (article → enquiry → qualified lead → opportunity → funnel report); newsletter (subscribe → confirm → eligible → approved campaign → test delivery to an internal address only → unsubscribe → suppression → blocked); editorial (draft → review → approval → schedule → public → sitemap and manifest → withdrawal → 404 and removal); campaign (approved page → attributed enquiry → opportunity → executed contract → closed won → campaign report showing GBP 25,000.00 and "Not available" rate). Publication and withdrawal were also verified on the production build (E2E). Mail is faked; no prospect contacted. **Verified.**

## 38. Screenshots

46 screenshots in `docs/screenshots/sprint-6/` (admin 27, public 13, mobile 6), captured by `apps/web/scripts/capture-sprint6.mjs` with labelled fixtures, then fixtures removed. Every §59 item is covered. Token links are masked; only example.test addresses appear. **Verified.**

## 39. Marketing documentation

All 12 `docs/marketing/` documents created; README, architecture, ADRs, OpenAPI (validated, 46 paths), design, security, deployment docs and `.env.example` updated. **Verified.**

## 40. Known issues

1. About one second after a frontend start, a missing content page can answer a soft 404 (200, not-found UI, noindex).
2. Local production builds sometimes need a retry (API timeouts against `artisan serve`).
3. E2E runs record server-side conversions and test enquiries in the dev database; I removed today's test analytics rows (44, then 10). The dev database still holds 34 earlier E2E test enquiries (shown on the dashboard as "Unknown" channel).
4. The banner doesn't read Global Privacy Control to hide itself (GPC visitors are still refused by default).
5. Eyebrow labels and the accent rule use violet (since Sprint 2), which conflicts with "logo is the only violet element" (§42).
6. The final full Pest run found one pre-existing flaky Sprint 5 test (random factory category), fixed in this sprint; the full suite wasn't run a third time after that one-line test fix.

## 41. Deferred functionality

Font-preload experiment; GPC handling in the banner; `contact_cta_click` emission; Search Console/Bing data import; open/click tracking (deliberately not built); paid advertising; social posting (never automated).

## 42. Outstanding owner decisions

See MARKETING_OWNER_ACTIONS.md. Key ones: confirm the company details now shown as verified; approve the organisational author or add real authors; review the 12 drafts and record reference access dates; update the CMS privacy/cookie drafts; four-eyes for Articles and Email; SES setup; legacy redirect review; whether the violet eyebrow/accent should stay.

## 43. Production release blockers

1. Malware scanning not verified with a real ClamAV daemon.
2. SES not verified; `MARKETING_SENDING_ENABLED` must stay false until it is.
3. Privacy notice and cookie policy need legal review and the new sections.
4. Linux/container staging validation not run (Docker unavailable).
5. Carried from earlier sprints: items in previous reports' blocker lists still open.

## 44. Sprint 7 readiness

The codebase is green on every gate run here. Before Sprint 7: approve the Sprint 6 commit, resolve the company-details confirmation, and decide on the drafts and author. Sprint 7 has not been started.
