# CRM and commercial owner actions

Decisions and tasks only the business owner can take. Nothing here has been assumed by the platform. Defaults are the safest available until each item is decided.

| # | Action | Why | Current default |
|---|---|---|---|
| 1 | **Verify company facts** (legal name, company number, registered office, contact emails) in Company Settings | Proposals and quotations can't be approved without a verified legal name and contact email | Blocked until verified |
| 2 | **Confirm tax registration** (VAT or other) and, if registered, create and approve the tax rate | Quotations add tax only from an approved rate | No tax rate; "no tax applied" shown |
| 3 | Decide **approval thresholds** and when to turn on **four-eyes approval** | Separation of duties for proposals, quotations and documents | All policies off; self-approval recorded openly |
| 4 | Decide **CRM data retention** periods (contacts, leads, lost opportunities, communications, commercial documents) | UK GDPR storage limitation | Nothing deleted automatically except notification pruning; retention review dates are recorded per document |
| 5 | Approve the **privacy notice** wording covering CRM use (business contacts, sources, lawful basis: legitimate interests for B2B contact, consent for marketing) | Transparency obligations | Draft wording to be prepared with legal review (docs/content/LEGAL_REVIEW_CHECKLIST.md) |
| 6 | Review the wording of the **10 seeded email templates** (or deactivate them) before first use | Templates are used for emails to real prospects | Seeded active. Nothing is sent without a person choosing to send, and development uses the `log` mailer |
| 7 | Decide **standard terms**, payment terms and proposal validity periods | Proposals state terms; nothing is assumed | Entered per proposal |
| 8 | Configure **email delivery** (Amazon SES: verified domain, DKIM, SPF, DMARC, production access) and nominate authorised test recipients | No real email is sent until this exists | `log` mailer in development; see docs/deployment/EMAIL_DELIVERY_SES.md |
| 9 | Provide a **malware scanner** for production (ClamAV on the host or a sidecar) | Production release blocker for uploads | Uploads quarantined until a person reviews them |
| 10 | Decide whether a **hard 404 for unknown public URLs on first request** is needed (Proxy slug check) | Next.js streams a soft 404 (200 + noindex) on the very first hit | Soft 404 on first hit, real 404 afterwards |
| 11 | Approve creating **trigram search indexes** (`CREATE EXTENSION pg_trgm`) on the shared PostgreSQL server | Faster global search at volume | Not created |
| 12 | Nominate a **second approver** and assign roles to real staff | Four-eyes cannot run with one person | One administrator |
| 13 | Decide **stage probability guidance** for forecasts | Forecasts weight by assumed probability | Set per opportunity; empty means "not weighted" |
| 14 | Remove **development fixtures** before any shared or production use (`php artisan crm:fixtures --remove`, `procurement:fixtures --remove`, `portfolio:fixtures --remove`) | Fixtures are labelled samples only | Fixtures never created in production |
