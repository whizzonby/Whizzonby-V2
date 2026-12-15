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
