# Consent and Privacy (Marketing)

**Status:** Implemented in development (Sprint 6). The privacy notice and cookie policy wording needs owner and legal review before launch (owner actions); this document describes what the platform does.

## Cookies and storage

| Name | Type | Category | Purpose | Lifetime |
|---|---|---|---|---|
| `wz_consent` | First-party cookie | Essential | Remembers the visitor's cookie choice (version, analytics, marketing, time) | 180 days |
| Session and CSRF cookies on forms | First-party | Essential | Security of form submissions | Session |
| `wz_attr` | `sessionStorage` | Marketing (opt-in) | First and last campaign touch for attribution | Browser tab session |

No third-party cookies, advertising tags, social pixels, session recording or fingerprinting.

## Consent banner

Shown until a choice is made for the current consent version. "Accept optional cookies" and "Reject optional cookies" are equally prominent, one click each; "Choose cookies" offers per-category toggles. "Cookie settings" in the footer reopens it at any time. Changing the categories or wording changes `CONSENT_VERSION`, so everyone is asked again. Withdrawing marketing consent clears stored attribution immediately.

## Newsletter

Double opt-in with an unticked consent box. Evidence kept: consent time, consent wording version (`NEWSLETTER_CONSENT_VERSION`), privacy notice version, confirmation time, source. Tokens are stored as hashes. Subscribers manage topics or unsubscribe without logging in, by one click. Unsubscribe, complaint, hard bounce and staff suppression add a **hashed** entry to the shared suppression list, which the CRM also honours. Erasure removes the subscriber and their history but keeps the hashed suppression, so they are never re-added by mistake.

## Lawful basis (for the owner's privacy notice)

- Newsletter: consent.
- First-party analytics and attribution: consent (via the banner).
- Server-side conversion counts: no personal data stored.
- Enquiries and CRM: as described in the existing privacy notice draft (legitimate interests / steps before a contract), unchanged by Sprint 6.

## Rights requests

Subscribers can unsubscribe and change preferences themselves. Staff can suppress or erase a subscriber (audited) from Marketing → Newsletter subscribers, and check or add suppressions from Marketing → Suppression records. Exports need `marketing.subscribers.export` and are audited.
