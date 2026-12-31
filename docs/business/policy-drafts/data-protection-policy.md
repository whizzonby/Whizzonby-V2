# Data Protection Policy

> **DRAFT. Not approved or adopted. LEGAL REVIEW REQUIRED before use.** Complete every `[OWNER INPUT]`.

**Owner:** `[OWNER INPUT]` · **Version:** draft · **Approved by / on:** — · **Next review:** `[OWNER INPUT]`

## 1. Purpose
How Whizzonby handles personal data in line with UK data protection law. `[LEGAL REVIEW: confirm the legal framework wording]`

## 2. Controller details
- Controller: `[OWNER INPUT: registered legal name and number]`.
- ICO registration: `[OWNER INPUT: number, or confirmation that the fee doesn't apply]`.
- Contact for data protection matters: `[OWNER INPUT]`. A Data Protection Officer `[OWNER INPUT: is / is not]` required. `[LEGAL REVIEW]`

## 3. Personal data the website processes (evidenced)
| Processing | Data | Purpose | Retention (proposed, pending review) | Evidence |
|---|---|---|---|---|
| Website enquiries (including procurement enquiries) | Name, email, organisation, country, message, procurement details | Respond to the enquiry | Spam 30 days; closed enquiries 730 days | `config/whizzonby.php` → `enquiries` |
| Restricted document requests | Name, work email, organisation, job title, country, purpose | Decide and fulfil the request | Declined 180 days; decided 730 days; spam 30 days | `config/whizzonby.php` → `procurement.retention` |
| Document access links | Recipient email, download count and times | Controlled delivery and audit | With the request | `procurement_access_grants` |
| Abuse prevention | Keyed hash of IP address (never the raw IP) | Rate limiting and spam control | 30 days | `ResolveClientIp::hash` |
| Administrator accounts | Name, email, login events | Secure administration | Audit log 730 days | `docs/security/SECURITY_BASELINE.md` |
| CRM contacts and organisations (Sprint 5) | Name, job title, work email and phone, organisation, source and purpose, marketing status, do-not-contact | Business development and client relationships | `[OWNER DECISION]` | `contacts`, `organisations` |
| Interaction history (Sprint 5) | Activities, tasks, communications (email content as sent), notes | Record of the relationship; follow-ups | `[OWNER DECISION]` | `activities`, `crm_tasks`, `communications` |
| Commercial records (Sprint 5) | Proposals, quotations, contracts and documents naming contacts | Pre-contract and contract management | `[OWNER DECISION]`; retention review dates recorded per document | `proposals`, `quotations`, `contracts`, `commercial_documents` |
| Marketing suppression (Sprint 5) | Keyed hash of an email address | Honour opt-outs permanently | Indefinite (hash only) | `crm_suppressions` |

Lawful basis for each: `[LEGAL REVIEW]`.

## 4. Principles applied
- Data minimisation: forms ask only for what is needed; tender details are optional.
- Personal data is kept out of the audit log (redacted fields).
- No marketing lists are built from enquiries or requests.

## 5. Individuals' rights
`[OWNER INPUT + LEGAL REVIEW: how requests are received, verified and answered; timescales]`. Erasure is supported in the platform (enquiry erasure; retention pruning).

## 6. Processors and transfers
`[OWNER INPUT: hosting, email delivery and other processors; any international transfers]`.

## 7. Breaches
`[OWNER INPUT + LEGAL REVIEW: assessment and notification procedure]`.

## 8. Client data in engagements
`[OWNER INPUT: how client personal data is handled when Whizzonby acts as a processor]`.
