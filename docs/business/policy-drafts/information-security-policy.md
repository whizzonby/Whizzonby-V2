# Information Security Policy

> **DRAFT. Not approved or adopted. Not legally reviewed.** Complete every `[OWNER INPUT]` before approval. Do not describe anything that doesn't actually happen.

**Owner:** `[OWNER INPUT: name or role]` · **Version:** draft · **Approved by / on:** — · **Next review:** `[OWNER INPUT]`

## 1. Purpose and scope
This policy sets out how Whizzonby protects the confidentiality, integrity and availability of information it handles: its own and its clients'.
Scope: `[OWNER INPUT: which people (employees, contractors), systems and locations are covered]`.

## 2. Responsibilities
- Accountable for information security: `[OWNER INPUT: role]`.
- Everyone who works for or with Whizzonby is expected to `[OWNER INPUT: obligations, e.g. complete induction, report incidents]`.

## 3. Access control
Implemented in the Whizzonby platform (evidence: `docs/security/ACCESS_CONTROL.md`, role × route test matrix):
- Role-based access with separate permissions for editing, approval and publication.
- Multi-factor authentication required for every administrator outside a local development machine.
- Administrators can be deactivated immediately; their sessions and preview links stop working.

For other company systems (email, source code hosting, cloud accounts): `[OWNER INPUT: MFA, least privilege, joiner/leaver process]`.

## 4. Secure development
Evidenced in this repository (`docs/security/SECURITY_BASELINE.md`, CI workflows):
- Automated tests, static analysis, code style checks and dependency vulnerability audits on every change.
- Security headers, CSRF protection, rate limiting, output escaping and HTML sanitisation.
- Secrets kept out of source control; environment files excluded.

Code review and release approval for client work: `[OWNER INPUT]`.

## 5. Data protection in systems
- Confidential files are stored privately and served only after an authorisation check (procurement documents, project evidence).
- Restricted documents are shared through expiring, revocable links, never as email attachments.
- Personal data is minimised and deleted according to documented retention rules (`docs/business/PROCUREMENT_OWNER_ACTIONS.md` §D for open decisions).

## 6. Logging and monitoring
- The platform keeps an audit log of administrative actions and security events, with personal data redacted (evidence: `app/Modules/Audit`).
- Monitoring and alerting in production: `[OWNER INPUT: once production is deployed (Sprint 8)]`.

## 7. Incident management
`[OWNER INPUT: how incidents are reported, who decides, timescales for notifying clients and, where required, the ICO]`.

## 8. Suppliers
`[OWNER INPUT: how third-party services (hosting, email) are chosen and reviewed]`.

## 9. Review
This policy is reviewed `[OWNER INPUT: e.g. annually]` and after any significant incident or change.

*Certification status: none. This policy describes practice; it is not a certification (no ISO 27001, Cyber Essentials or similar is held unless recorded as verified in the platform).*
