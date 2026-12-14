# Threat Model (Sprint 1 scope)

Method: STRIDE over the components that exist today. To be revisited when enquiries (Sprint 2) and document uploads (Sprint 4) add new trust boundaries.

## Assets

1. Administrator accounts and sessions (highest value: control of published company information)
2. Company facts and their verification status (credibility and procurement trust)
3. Audit trail integrity
4. Future: procurement documents, enquiry personal data (UK GDPR)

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

## Out of scope in Sprint 1 (no code yet)

File uploads (malware scanning, content-type sniffing), public forms (spam, PII), payment, multi-tenant data. Each will extend this model in its sprint.
