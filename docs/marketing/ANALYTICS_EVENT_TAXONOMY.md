# Analytics Event Taxonomy

First-party analytics (ADR-049). Events are recorded only after analytics consent (client events) or by the server when it accepts a submission (conversions). No cookies, IP addresses, user agents, user or session identifiers are stored.

## Stored fields

`event`, `path` (no query string), `referrer_host` (another site's host only), `utm_source`, `utm_medium`, `utm_campaign`, `utm_content`, `utm_term` (allowlisted characters, 100 chars), `subject_slug` (content slug), `marketing_campaign_id`, `dedupe_key` (conversions), `is_fixture`, `created_at`.

## Client events (consent required)

| Event | When | Subject |
|---|---|---|
| `page_view` | Each page and client-side navigation | — |
| `service_view` | Service page | service slug |
| `industry_view` | Industry page | industry slug |
| `case_study_view` | Case study page | case study slug |
| `article_view` | Insights article | article slug |
| `campaign_landing_view` | Campaign landing page | landing page slug |
| `contact_cta_click` | Reserved for contact CTA clicks (not yet emitted) | — |

Never recorded: admin, previews, secure document links, newsletter token pages, the developer showcase.

## Server conversions (no consent needed: no personal data stored)

| Event | Recorded when | Dedupe key |
|---|---|---|
| `enquiry_submitted` | A non-spam project enquiry is stored | `enquiry:{id}` |
| `procurement_enquiry_submitted` | A non-spam procurement enquiry is stored | `enquiry:{id}` |
| `document_request_submitted` | A document request is stored | `document-request:{id}` |
| `public_document_download` | A public document is downloaded | per request |
| `newsletter_confirmation` | A double opt-in completes | `newsletter:{id}` |

## Retention and aggregation

`analytics:aggregate` (daily, 00:20) rolls raw events into `analytics_daily` by day, event, path, source, medium and campaign, keeping fixtures separate, and deletes raw events older than 30 days.

## Adding an event

Add it to `Analytics::CLIENT_EVENTS` or `SERVER_EVENTS`, to the Next.js relay allowlist (`app/api/analytics/route.ts`) for client events, and to this document. Never add an event that carries personal data.
