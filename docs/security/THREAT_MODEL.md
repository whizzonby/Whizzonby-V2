# Threat Model (Sprints 1–3)

Method: STRIDE over the components that exist today. To be revisited when enquiries (Sprint 2) and document uploads (Sprint 4) add new trust boundaries.

## Assets

1. Administrator accounts and sessions (highest value: control of published company information)
2. Company facts and their verification status (credibility and procurement trust)
3. Audit trail integrity
4. Enquiry personal data (UK GDPR), since Sprint 2
5. Future: procurement documents

## Trust boundaries

```mermaid
flowchart LR
  I((Internet)) -->|TB1 HTTPS| P[Reverse proxy]
  P -->|TB2| W[Next.js]
  P -->|TB2| A[Laravel /admin + /api]
  W -->|TB3 server-to-server| A
  A -->|TB4| D[(PostgreSQL / Redis / S3)]
```

## STRIDE

| Threat | Example | Controls | Residual |
|---|---|---|---|
| **S**poofing | Credential stuffing or phishing of an admin password | Mandatory TOTP MFA, login rate limiting, breached-password check (production), generic error messages | Low. Real-time phishing of TOTP is possible; WebAuthn/passkeys are a candidate upgrade. |
| **S**poofing | Session theft | HttpOnly, Secure, SameSite cookies; encrypted DB sessions; regeneration on login; 60-minute idle timeout | Low |
| **T**ampering | Lower-privileged admin publishes unverified "facts" | Separate `settings.verify` permission; model-level guard; value change clears verification; audit trail | Low |
| **T**ampering | Crafted Livewire payload sets fields the UI disabled | Disabled fields aren't dehydrated, **plus** model `saving` guards and post-save role checks in a transaction | Low |
| **T**ampering | Malicious navigation URL (`javascript:`) | Validation plus `isSafeUrl` at output (defence in depth) | Low |
| **R**epudiation | Admin denies making a change | Append-only audit with actor, IP, user agent, request ID; MFA ties the action to a person | Low. DB superusers could still alter rows; ship logs to CloudWatch in production. |
| **I**nformation disclosure | Internal settings leak via public API | Code allowlist plus DB flags, explicit resource, tests with a tampered DB flag | Low |
| **I**nformation disclosure | Stack traces or versions in errors or health check | Generic API envelope; health returns only a status; `X-Powered-By` removed | Low |
| **I**nformation disclosure | Admin identities leak to third parties | Local avatar provider; no external fonts or scripts; CSP | Low |
| **I**nformation disclosure | Unfinished pages indexed | noindex/robots everywhere except explicitly indexable production; sitemap lists only `live` routes | Low |
| **D**enial of service | API flooding | Per-IP rate limit; cached public payloads; Next.js cache absorbs reads | Medium, until CloudFront/WAF exists in production |
| **E**levation of privilege | Administrator grants self Super Administrator | Can't change own roles; Administrators can't assign Administrator or Super Administrator; server-side re-check | Low |
| **E**levation of privilege | Deactivated admin keeps a session | Sessions deleted on deactivation; `EnsureAdminIsActive` on every request | Low |

## Sprint 2 additions

New boundary **TB5:** anonymous visitors submit enquiries (Internet → Next.js server action → Laravel `POST /api/v1/enquiries`). Staff upload images (admin → media disk).

| Threat | Example | Controls | Residual |
|---|---|---|---|
| **S**poofing | Attacker forges `X-Client-IP` to dodge rate limits | Header trusted only with a valid internal token | Low |
| **T**ampering | Stored XSS through CMS rich text or enquiry text | Server-side HTML sanitiser for CMS; enquiry text rendered escaped in admin and email; React escaping | Low |
| **T**ampering | Polyglot or script-bearing image upload | Content sniffing, GD re-encode, private disk, `nosniff`, served with its stored MIME type only | Low |
| **R**epudiation | Staff deny changing an enquiry's status | Audit log for every change; append-only notes with author | Low |
| **I**nformation disclosure | Enquiry PII leaks via logs or audit | PII excluded from audit diffs; IP only as an HMAC; mail logged locally only | Low |
| **I**nformation disclosure | Unpublished or private media fetched by URL guessing | UUID names; 404 unless the asset is public | Low |
| **I**nformation disclosure | Draft legal pages exposed | Publish guard; API returns published pages only | Low |
| **D**enial of service | Form flooding, mailbox flooding | Honeypot, timing, per-IP hourly and daily limits, duplicate suppression, queued mail with retries | Medium, until WAF/bot protection in production |
| **E**levation of privilege | Content Manager reads enquiries | `enquiries.*` not granted; policies tested per role | Low |

## Still out of scope

Document uploads for procurement (malware scanning; Sprint 4), payment, multi-tenant data.

## Sprint 3 additions

New assets: **portfolio claims** (credibility), **private evidence** (may include client confirmations and repository locations), **draft previews**.

| Threat | Example | Controls | Residual |
|---|---|---|---|
| **T**ampering | An editor changes an approved claim to something unverified | Fingerprint reset to Draft; public fingerprint check; audit log; history | Low |
| **T**ampering | Direct database edit of a published claim | Public read model hides fingerprint mismatches | Low |
| **T**ampering | Malicious SVG diagram (XSS, XXE, tracking) | Allowlist sanitiser, sandbox CSP, `<img>` rendering | Low |
| **I**nformation disclosure | Evidence or internal notes leak via API or audit | Explicit presenter; evidence permission; redaction | Low |
| **I**nformation disclosure | Draft found via guessed URL, sitemap, search, related content, cache | Single snapshot; 404 for drafts; tested per channel | Low |
| **I**nformation disclosure | Leaked preview link | 30-minute expiry, record-bound, issuer deactivation revokes, noindex and no-store, no referrer | Medium (a link is a bearer credential while valid); don't share links outside the team |
| **I**nformation disclosure | Screenshots containing personal data or secrets | Images private until explicitly permitted; checklist; fixtures can't be published | Medium: relies on the reviewer's inspection |
| **S**poofing / **R**epudiation | Approver denies approving a claim | Reviewer, date and fingerprint recorded in append-only history plus audit | Low |
| **E**levation of privilege | Content Manager approves their own claims | `portfolio.approve` not granted; enforced server-side | Low |
| **I**nformation disclosure | Open redirect or `javascript:` link via product URLs | https-only validation, store host pinning, verified flag | Low |

## Sprint 4 additions (procurement)

### New assets
Restricted and internal procurement documents; supplier evidence (registration confirmations, certificates, insurance schedules); insurance policy numbers and supplier identifiers; internal tender opportunities, decisions and notes; document requesters' personal data; access tokens and verification codes.

### New trust boundaries
Visitor ↔ Next.js access page and download routes; Next.js ↔ API access endpoints (internal token); administrator uploads ↔ private storage; generated PDFs ↔ Dompdf.

### STRIDE

| Threat | Example | Mitigation |
|---|---|---|
| Spoofing | Someone forwards or guesses an access link | ~381-bit tokens; hashed at rest; expiry, limits, revocation; optional email code; uniform 404; rate limiting. Bearer limitation documented. |
| Spoofing | Requester gives someone else's email | Link goes only to the given address; approval is a human decision; neutral emails reveal nothing about the document |
| Tampering | Replacing an approved file | Versions immutable; SHA-256 recorded at every step; new file = new version = fresh approval |
| Tampering | Changing a capability statement's claims after approval | Frozen snapshot + checksum; integrity check withdraws the PDF when a source claim is no longer approved |
| Tampering | Malicious PDF upload (scripts, launch actions) | Byte-level type check, active-content rejection, quarantine, manual security review before approval |
| Repudiation | "I didn't approve that" | Append-only approval and status histories with user and time; audit log |
| Information disclosure | Internal document or opportunity exposed through the API | Allowlisted read model; internal visibility never listed; no public opportunity route; tests assert absence |
| Information disclosure | IDOR on downloads (guessing slugs or UUIDs) | Public route serves only public, published, unexpired, cleared versions; restricted files only via grants bound to a version; admin route permission-checked |
| Information disclosure | A document reclassified as Internal Only is still reachable through links issued earlier | Grants re-check the document's visibility on every use; Internal Only blocks all grant access (regression test added in Sprint 4 review) |
| Information disclosure | Token leakage via referrer, cache or logs | `no-referrer`, `no-store`, `noindex`; tokens never logged; access pages have no third-party resources |
| Information disclosure | SSRF or local file read through the PDF renderer | Remote disabled; chroot to `resources/pdf`; no user HTML, URLs or paths reach the renderer |
| Denial of service | Request or code-guessing floods | Per-visitor rate limits; per-code attempt limits; per-link code budget |
| Elevation of privilege | A preparer approving their own document | Separate permissions; workflow services enforce them; model hooks block direct status writes |

### Residual risks
No automated malware scanning; bearer links; cold-start proxy bypass (no data exposed); approvals not four-eyes by default. See SECURITY_BASELINE.md.

## Sprint 5 additions (CRM and commercial)

| Threat | Mitigation |
|---|---|
| Staff without CRM roles reading prospects' personal data | Permission families `crm.*`, `commercial.*`; policies on every resource; content roles hold none; global search uses scoped queries |
| Leakage of CRM data to the public site | No public routes (tested); the Next.js app has no CRM client code |
| An author approving their own proposal or document | Four-eyes policies (ADR-040); self-approval recorded when off |
| Fabricated "won" deals or contracts | Closing as won needs evidence or an executed contract; execution needs evidence and an execute permission; acceptance never creates a contract |
| Malicious uploads (commercial documents) | PDF-only by content, structure checks, quarantine until scanned or reviewed, private storage, download as attachment |
| Formula injection through CSV exports | Formula neutralisation; export permission; audit |
| Unwanted emails to prospects | No automatic sending; suppression list checked; marketing needs consent; `log` mailer in development |
| Wrong financial figures (float rounding, mixed currencies) | Decimal maths, per-line half-up rounding, per-currency totals, tests |
| Duplicate or merged records losing data | Merge preview, references re-pointed in a transaction, merged records kept as archived pointers, restrictive marketing status wins |
| Stale or missing public pages after publication | Immediate revalidation; outages never cached as 404 (ADR-038) |

## Sprint 6 threats and controls

| Threat | Control |
|---|---|
| Unreviewed content published, or a published page changed without review | Immutable approved versions; edits return content to Draft; four-eyes configurable |
| Subscriber enumeration through the newsletter form | Identical 202 answer for every case; throttling; honeypot |
| Marketing email to people who didn't consent or opted out | Double opt-in; frozen audience; per-message eligibility recheck; suppression wins |
| Forged delivery webhooks | SNS signature and certificate checks, topic allowlist, timestamp window, dedupe |
| Open redirects or redirect loops | Internal destinations only; loop, chain and conflict validation |
| Tracking or profiling visitors | No identifiers, no third parties, consent first, data minimised |
| Analytics endpoint abuse | Same-origin relay with internal token; allowlisted events; rate limit; 204 always |
| Arbitrary text on a generated image under our domain | Image renders only published titles looked up by slug |
| A stale route manifest hiding a publication | Generation counter discards fetches started before invalidation |
| Fixture removal deleting real company facts | Restore only values still equal to the fixture value |
