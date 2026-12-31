# Database Architecture

PostgreSQL. All timestamps are `timestamp(0) without time zone` holding **UTC** (`APP_TIMEZONE=UTC`). Primary keys are `bigint` identity (`id()`). `media_assets` also has a public-safe `uuid`.

## Implemented schema (Sprint 1; Sprint 2 tables in the table list below)

```mermaid
erDiagram
    users ||--o{ sessions : has
    users ||--o{ model_has_roles : "assigned"
    roles ||--o{ model_has_roles : ""
    roles ||--o{ role_has_permissions : ""
    permissions ||--o{ role_has_permissions : ""
    users ||--o{ audit_logs : "actor (nullOnDelete)"
    users ||--o{ pages : "created_by / updated_by"
    users ||--o{ site_settings : "verified_by / updated_by"
    users ||--o{ media_assets : "uploaded_by"
    pages ||--o| seo_metadata : "seoable (morph)"
    media_assets ||--o{ seo_metadata : "og_image"
    navigation_menus ||--o{ navigation_items : contains
    navigation_items ||--o{ navigation_items : "parent (cascade)"
    pages ||--o{ navigation_items : "page_id (nullOnDelete)"

    users {
      bigint id PK
      string email UK
      string password "bcrypt"
      bool is_active "indexed"
      timestamp deactivated_at
      text app_authentication_secret "encrypted cast"
      text app_authentication_recovery_codes "encrypted cast"
      timestamp last_login_at
    }
    site_settings {
      bigint id PK
      string group
      string key
      json value
      bool is_public
      bool is_verified
      timestamp verified_at
    }
    audit_logs {
      bigint id PK
      bigint user_id FK
      string event "indexed"
      morph auditable
      json old_values "redacted"
      json new_values "redacted"
      string ip_address
      string request_id
      timestamp created_at "indexed"
    }
    pages {
      bigint id PK
      string slug UK
      string status "draft|published"
      timestamp published_at
      timestamp deleted_at "soft delete"
    }
    navigation_items {
      bigint id PK
      string link_type "page|url"
      bigint page_id FK
      string url
      bool is_visible
      smallint sort_order
    }
```

## Tables

| Table | Purpose | Constraints and indexes | Deletion and retention |
|---|---|---|---|
| `users` | Administrators only (no public accounts) | `email` unique; `is_active` index | **Never deleted.** Deactivated instead (policy returns false for delete). |
| `password_reset_tokens` | Laravel password reset | PK `email` | Expired tokens purged hourly (`auth:clear-resets`) |
| `sessions` | DB-backed sessions, so they can be revoked | FK `user_id` → users **cascade**; `last_activity` index | Deleted when an account is deactivated; GC by Laravel |
| `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` | spatie/laravel-permission 8 | Package-defined FKs and uniques | Permissions synced from code by `RolesAndPermissionsSeeder` |
| `site_settings` | Company, branding, contact, legal and system settings | unique (`group`,`key`); index (`is_public`,`is_verified`); FKs → users **nullOnDelete** | Kept; changes audited |
| `social_links` | Company social profiles | `platform` unique; `is_published` index | Hard delete (audited) |
| `pages` | CMS pages. Sprint 2 adds `type` (standard/legal), `introduction`, `sections` (**jsonb**, typed and validated), `featured_image_id`, and `legal_review_status`/`legal_reviewed_by`/`legal_reviewed_on` | `slug` unique; index (`status`,`published_at`) | **Soft delete** (restorable); force delete disabled by policy. Legal pages can't be published without an approved review. |
| `seo_metadata` | Per-record SEO overrides (polymorphic) | unique (`seoable_type`,`seoable_id`); FK `og_image_id` **nullOnDelete** | Follows its owner |
| `media_assets` | File metadata plus licence/source (asset register) | `uuid` unique; unique (`disk`,`path`); `visibility` index (default **private**) | Soft delete. Upload UI since Sprint 2 (re-encoded; served via `/media/{uuid}.{ext}` only when public). |
| `navigation_menus` | `header`, `footer` | `key` unique | Structural (seeded) |
| `navigation_items` | Menu entries (two levels). Sprint 2 adds `service_id` and `style` (`link`/`cta`) | FK menu **cascade**; parent **cascade**; page **nullOnDelete**; service **restrictOnDelete** (a linked service can't be deleted); index (menu, parent, sort) | Hard delete (audited) |
| `site_settings` (Sprint 2 column) | `verification_reset_at`: when an edit cleared verification | — | — |
| `services` | The seven service pages (structured **jsonb** lists: challenges, capabilities, deliverables, technologies, engagement models, FAQs) | `slug` unique (code allowlist); FK `featured_image_id` **nullOnDelete**; `updated_by` **nullOnDelete** | Soft delete; blocked while navigation links to it |
| `service_related` | Related-service pivot | FKs **cascade** both ways; `sort_order` | Follows services |
| `enquiries` | Website project enquiries (**personal data**) | `reference` unique (`WZ-XXXXXXXX`); indexes `category`, `assigned_to`, `email`, (`status`,`created_at`); `fingerprint` for duplicate detection; FK `assigned_to` **nullOnDelete** | `ip_hash` nulled after 30 days; spam deleted after 30 days; closed/answered deleted after 730 days (`enquiries:prune`, daily). Admin "Erase" for data-subject requests. |
| `enquiry_notes` | Internal notes on an enquiry | FK enquiry **cascade**; FK user **nullOnDelete** | **Append-only** (no edit or delete in the app); removed with the enquiry |
| `audit_logs` | Append-only security and admin trail | indexes `event`, `created_at`, (`user_id`,`created_at`); FK user **nullOnDelete** | Immutable in the application; pruned after `AUDIT_LOG_RETENTION_DAYS` (default 730) by scheduled `model:prune` |
| `cache`, `jobs`, `job_batches`, `failed_jobs` | Laravel framework tables (database drivers for hosts without Redis) | framework defaults | framework defaults |

## Sensitive data handling

- Passwords use bcrypt (`hashed` cast; `BCRYPT_ROUNDS=12`).
- MFA secret and recovery codes use the `encrypted` cast (AES-256 with `APP_KEY`) and are `$hidden` from serialisation. A test asserts the raw column is not plaintext.
- Audit records **redact** passwords, tokens and MFA material (`AuditLogger::ALWAYS_REDACT` plus per-model `auditRedacted()`).
- Failed logins store only `sha256(lowercased email)`, never the typed email or password.
- Sessions are encrypted (`SESSION_ENCRYPT=true`).
- Enquiries never store a raw IP address: `ip_hash` is an HMAC-SHA256 keyed with `APP_KEY`, used only for abuse correlation, and nulled after 30 days. Enquiry personal fields are excluded from audit diffs (only status and assignment changes are audited).

## Seeding

| Seeder | Environments | Content |
|---|---|---|
| `DatabaseSeeder` → `RolesAndPermissionsSeeder`, `NavigationMenusSeeder` | All (production-safe) | Roles, permissions, empty header and footer menus |
| `ContentSeeder` | All (idempotent; doesn't overwrite edits) | The seven services (proposed copy), four **draft** legal pages, header and footer navigation with future sections hidden |
| `DevelopmentSeeder` | **Refuses to run in production** | One `[DEV]` account per role on `@example.test`; the spec's *proposed* branding stored **unverified**; a `[DEV]` draft page; navigation fixtures pointing only at dev routes. **No company facts.** |

## Migrations

Version-controlled in `apps/backend/database/migrations`. Verified on PostgreSQL: `migrate`, then `migrate:rollback`, then `migrate` again, all clean (also run in CI).

## Future tables (not created, documented only)

Created by the sprint that needs them, never speculatively: `organisations`, `contacts`, `follow_ups`, `proposals` (Business Development, Sprint 5); `articles`, `newsletter_subscribers` (Marketing); `redirects` (SEO). See [MODULE_BOUNDARIES.md](MODULE_BOUNDARIES.md).

## Sprint 3: portfolio, products, industries

Migration `2026_12_16_000100_create_portfolio_tables` (tested: migrate, rollback, migrate).

```mermaid
erDiagram
  projects ||--o{ project_service : ""
  projects ||--o{ project_industry : ""
  projects ||--o{ project_technology : ""
  projects ||--o{ project_media : ""
  projects ||--o{ project_evidence : ""
  projects ||--o| case_studies : "one canonical"
  projects |o--o{ products : ""
  services ||--o{ project_service : ""
  industries ||--o{ project_industry : ""
  industries ||--o{ industry_service : ""
  services ||--o{ industry_service : ""
  technologies ||--o{ project_technology : ""
  media_assets ||--o{ project_media : ""
  media_assets |o--o{ products : "logo"
  projects ||--o{ content_approvals : "morph"
  case_studies ||--o{ content_approvals : "morph"
  products ||--o{ content_approvals : "morph"
  users ||--o{ preview_tokens : "issued"
  enquiries }o--o| projects : "context"
  enquiries }o--o| case_studies : "context"
  enquiries }o--o| products : "context"
  enquiries }o--o| industries : "context"
```

| Table | Purpose | Constraints and deletion | Notes |
|---|---|---|---|
| `projects` | Public claims + private verification record + workflow | `slug` unique; indexes (`publication_status`,`published_at`), (`is_featured`,`display_order`), `classification`, `implementation_status`; soft delete; user FKs **nullOnDelete** | `approved_fingerprint` = SHA-256 of the material claims at approval |
| `project_service`, `project_industry`, `project_technology` | Relationships | composite PK; project **cascade**; service/industry/technology **restrictOnDelete** | `sort_order` |
| `project_media` | Screenshots, logos, photos, diagrams | unique (`project_id`,`media_asset_id`); asset **restrictOnDelete** | `publish_permitted`, `is_cover`, diagram `title`/`description`/`version` |
| `project_evidence` | **Private** evidence | project **cascade**; file on the private `evidence` disk | `verified_at`/`verified_by`; reference and notes redacted from the audit log |
| `case_studies` | Engineering narrative | `project_id` **unique** (one canonical page) and **restrictOnDelete**; `slug` unique; soft delete | jsonb lists + typed `sections` |
| `products` | What a product does | `slug` unique; project **nullOnDelete**; logo **nullOnDelete**; soft delete | links stored with `*_verified` flags |
| `industries` | Seven sector pages | `slug` unique (fixed list); soft delete; simple draft/published | jsonb lists; `industry_service` pivot |
| `technologies` | Reusable labels | `slug` unique; used technologies can't be deleted | no landing pages |
| `content_approvals` | Publication history | morph; index (type, id, created_at) | **append-only** (update/delete throw) |
| `preview_tokens` | Expiring draft previews | `token_hash` unique (SHA-256 only); `expires_at` index; creator **cascade** | 30-minute lifetime |
| `media_assets.is_fixture` | Development fixture flag | — | can never be made public |
| `enquiries.project_id` / `product_id` / `case_study_id` / `industry_id` | Validated enquiry context | **nullOnDelete** | only published references are stored |

**Publication safeguards in the data layer:** workflow columns are not mass assignable and can only change inside `PublicationWorkflow` (transactions with row locks). Public reads require `publication_status = published`, approval columns present **and** the stored fingerprint matching the current claims, so even a direct SQL edit of a claim hides the record.

**Seeding:** `PortfolioSeeder` (called by `ContentSeeder`; safe everywhere): 27 technologies, 7 published industries, 7 **draft** project candidates (no permissions, unverified evidence), and navigation. Development only: `php artisan portfolio:fixtures --images|--publish|--remove`.

## Sprint 4: procurement centre

Migration `2026_12_17_000100_create_procurement_tables` creates 28 tables and adds no columns to earlier tables. Rollback was tested: migrate, rollback, migrate.

```mermaid
erDiagram
  procurement_documents ||--o{ procurement_document_versions : "versions (restrict)"
  procurement_document_versions ||--o{ procurement_document_approvals : "history (restrict)"
  procurement_documents ||--o{ procurement_document_requests : "requested (restrict)"
  procurement_document_requests ||--o{ procurement_access_grants : "grants (cascade)"
  procurement_document_versions ||--o{ procurement_access_grants : "bound to (restrict)"
  procurement_document_versions ||--o{ procurement_document_downloads : "audited (restrict)"
  procurement_access_grants |o--o{ procurement_document_downloads : ""
  capability_statement_templates ||--o{ capability_statements : ""
  capability_statements ||--o{ capability_statement_versions : "snapshots (restrict)"
  capability_statement_versions |o--o| procurement_document_versions : "generated PDF"
  capability_statements |o--o| procurement_documents : "library entry"
  capability_statements ||--o{ capability_statement_service : ""
  capability_statements ||--o{ capability_statement_industry : ""
  capability_statements ||--o{ capability_statement_project : ""
  capability_statements ||--o{ capability_statement_supplier_credential : ""
  supplier_credentials ||--o{ capability_statement_supplier_credential : ""
  procurement_documents |o--o{ procurement_readiness_requirements : "evidence"
  procurement_documents |o--o{ compliance_topics : "related policy"
  procurement_opportunities ||--o{ procurement_opportunity_status_history : "cascade"
  procurement_opportunities ||--o{ procurement_qualification_checks : "cascade"
  procurement_opportunities ||--o{ procurement_opportunity_requirements : "cascade"
  procurement_opportunities ||--o{ procurement_opportunity_service : ""
  procurement_opportunities ||--o{ procurement_opportunity_industry : ""
  enquiries |o--o{ procurement_opportunities : "origin (nullOnDelete)"
  enquiries ||--o| enquiry_procurement_details : "cascade"
  procurement_deadlines ||--o{ procurement_reminders : "sent once per offset"
  procurement_opportunities ||--o{ procurement_deadlines : "morph"
  supplier_registrations ||--o{ procurement_deadlines : "morph"
  supplier_credentials ||--o{ procurement_deadlines : "morph"
  insurance_policies ||--o{ procurement_deadlines : "morph"
```

| Table | Purpose | Constraints and deletion | Notes |
|---|---|---|---|
| `procurement_documents` | Library entry: title, category, **visibility** (public / on_request / internal) | `slug` unique; `category`, `visibility` indexed; user FKs **nullOnDelete** | withdrawal and archive timestamps; `requires_email_verification`; `is_fixture` |
| `procurement_document_versions` | One immutable file per version, with its own lifecycle | document **restrictOnDelete**; `uuid` unique (storage name); unique (document, `version_number`); `status`, `scan_status`, `review_date`, `expiry_date` indexed | SHA-256 `checksum`, size, page count, original filename (metadata only); uploaded/submitted/approved/published by; security review record |
| `procurement_document_approvals` | Approval history | version **restrictOnDelete** | append-only: action, from/to status, note, user |
| `procurement_document_requests` | Restricted-document requests (personal data) | `reference` unique; document **restrictOnDelete**; `status`, `created_at`, `fingerprint` indexed | assignment, internal notes, decision; HMAC `ip_hash`; fingerprint deduplicates repeats |
| `procurement_access_grants` | Secure delivery | request **cascade**; version **restrictOnDelete**; `token_hash` unique (SHA-256 only); `expires_at` indexed | download limit and count; hashed verification code and session; revocation |
| `procurement_document_downloads` | Download audit | version **restrictOnDelete**; grant/user **nullOnDelete**; `downloaded_at` indexed | channel (public / grant / admin); never stores tokens |
| `supplier_registrations` | Procurement portals and supplier registers | `status`, `renewal_date`, `expiry_date`, `verification_status` indexed | **no password column**; public display needs `verified` + `is_public`; evidence on the private `procurement_evidence` disk |
| `supplier_credentials` | Company certifications and individual qualifications | `credential_type`, `status`, `verification_status`, `expiry_date` indexed | `holder_type` separates company from individual; expired, revoked or withdrawn credentials are excluded from public claims |
| `insurance_policies` | Insurance records | `insurance_type`, `expiry_date`, `verification_status` indexed | policy reference and amount private unless `disclosure_approved` (and `disclose_amount`) |
| `procurement_readiness_requirements` | Internal readiness checklist | `category`, `applicability`, `status`, `expiry_date` indexed; evidence document **nullOnDelete** | seeded **Missing**; official source URL |
| `compliance_topics` | Approved compliance statements for `/procurement/compliance` | `key` unique; `status` indexed | `basis` (implemented control / internal commitment / approved policy / independent credential); approved by fingerprint |
| `capability_statement_templates` | Seven variants | `key` unique | default audience, focus, service and industry selections |
| `capability_statements` | Configured statement | `slug` unique; template **restrictOnDelete**; `status` indexed | pivots `capability_statement_service`, `_industry`, `_project`, `_supplier_credential` (**cascade**, composite PK) |
| `capability_statement_versions` | Generated versions | statement **restrictOnDelete**; unique (statement, `version_number`); document version **restrictOnDelete** | jsonb **snapshot** of the exact approved data used |
| `procurement_opportunities` | Internal tender register | `reference` unique; `status`, `submission_deadline` indexed; enquiry **nullOnDelete** | deadlines `timestamptz` + `deadline_timezone`; values only when published by the buyer; decision by/at |
| `procurement_opportunity_status_history` | Lifecycle history | opportunity **cascade** | from, to, user, comment |
| `procurement_qualification_checks` | Bid qualification checklist | opportunity **cascade** | area, mandatory, outcome (met / not met / unknown / n/a), evidence, assessor |
| `procurement_opportunity_requirements` | Individual tender requirements | opportunity **cascade**; procurement document **nullOnDelete** | mandatory/desirable, category, source document and reference, status, due date |
| `procurement_deadlines` | All tracked dates | polymorphic; unique (type, id, `kind`); `due_at` (`timestamptz`) indexed | original IANA timezone; managed rows synchronised from their source |
| `procurement_reminders` | Reminder ledger | deadline **cascade**; unique (deadline, `offset_key`, `deadline_due_at`) | makes reminders idempotent; a moved deadline re-arms |
| `procurement_mail_log` | Email idempotency | `idempotency_key` unique | pruned after 90 days (proposed) |
| `enquiry_procurement_details` | Procurement fields for an enquiry | `enquiry_id` unique, **cascade** | erased with the enquiry |

**Data layer safeguards:** workflow, verification and disclosure columns are not mass assignable and change only inside `DocumentWorkflow`, `DocumentRequestService`, `CapabilityStatements` and `OpportunityWorkflow` (transactions with row locks). A version's file can never change; once submitted, its metadata is frozen; status changes only through the workflow; only unsubmitted drafts can be deleted (model guards throw otherwise). Files live on two private disks (`procurement_documents`, `procurement_evidence`) that no web route maps.

**Retention (proposed defaults, owner and legal review pending; `procurement:prune`, daily):** decided requests and their grants are erased 730 days after the decision, declined requests after 180 days, spam after 30 days; IP hashes are nulled after 30 days; download logs are kept for 730 days; the mail log for 90 days. Corporate records (documents, versions, registrations, credentials, insurance, opportunities) are not deleted automatically. Personal data in procurement enquiries follows the existing enquiry retention. None of these periods is a statutory requirement.

**Seeding:** `ProcurementSeeder` (called by `DatabaseSeeder` and `ContentSeeder`; idempotent, safe everywhere): the seven templates, the readiness checklist (all Missing or under assessment), draft compliance statements and the Procurement navigation. No registrations, credentials, insurance, documents or opportunities. Development only: `php artisan procurement:fixtures [--remove]`, which creates `[DEV FIXTURE]` records through the real workflows.

**Sprint 5 (CRM) relationships, intended:** `procurement_opportunities` and procurement enquiries will gain nullable `organisation_id` / `contact_id` FKs to the CRM's `organisations` and `contacts`; opportunities become pipeline records or link to them, `responsible_user_id` stays the assignment, status history and requirements become activities and tasks, and capability statements attach to proposals. No second lead store will be created.

## Sprint 5: CRM, commercial management and governance

Three migrations, each tested up → down → up on the test database:
- `2026_12_31_000100_create_governance_and_notification_tables`: `approval_policies`, `notifications` (Laravel/Filament format plus `dedupe_key`, unique per notifiable), `notification_preferences`, and `capability_statements.submitted_by`.
- `2026_12_31_000200_create_business_development_tables`: `organisations`, `organisation_relationships`, `contacts`, `crm_suppressions` (HMAC-hashed addresses), `leads`, `lead_service`, `lead_status_history`, `partnerships`, `partnership_service`, `commercial_opportunities`, `commercial_opportunity_service`, `commercial_opportunity_stage_history`, `commercial_qualification_items`, `activities`, `crm_tasks`, `communication_templates`, `communications`. It adds `leads.converted_opportunity_id`, and `procurement_opportunities.organisation_id` / `contact_id` (nullable, null on delete).
- `2026_12_31_000300_create_commercial_tables`: `commercial_documents`, `commercial_document_versions`, `commercial_tax_rates`, `proposals`, `proposal_project`, `proposal_versions`, `proposal_events`, `quotations`, `quotation_items`, `quotation_versions`, `contracts`, `contract_milestones`, `contract_events`, `communication_attachments`.

Conventions: references are 8-character prefixed codes (`LD-`, `CO-`, `PR-`, `QT-`, `CT-`). Money is `numeric(15,2)` with a 3-letter currency on the same row (ADR-044). Instants are `timestamptz`, plus an IANA timezone where people chose a local time (tasks). History tables are append-only. Versions are immutable and `restrict` deletion of what they point to. Every business table has `is_fixture` so development fixtures can be found and removed. `leads.enquiry_id` and `commercial_opportunities.procurement_opportunity_id` are unique, which makes conversion and tender linking idempotent at the database level.

```mermaid
erDiagram
  organisations ||--o{ contacts : employs
  organisations ||--o{ organisation_relationships : "types"
  organisations ||--o{ leads : ""
  organisations ||--o{ commercial_opportunities : ""
  organisations ||--o{ partnerships : "restrict"
  enquiries ||--o| leads : "converted (unique)"
  leads ||--o{ lead_status_history : ""
  leads ||--o| commercial_opportunities : "converted_opportunity_id"
  procurement_opportunities ||--o| commercial_opportunities : "linked (unique)"
  commercial_opportunities ||--o{ commercial_opportunity_stage_history : ""
  commercial_opportunities ||--o{ commercial_qualification_items : ""
  commercial_opportunities ||--o{ activities : ""
  commercial_opportunities ||--o{ communications : ""
  commercial_opportunities ||--o{ proposals : ""
  commercial_opportunities ||--o{ quotations : ""
  commercial_opportunities ||--o{ contracts : ""
  proposals ||--o{ proposal_versions : "immutable (restrict)"
  proposals ||--o{ proposal_events : "append-only"
  proposals }o--o{ projects : "proposal_project (approved only)"
  quotations ||--o{ quotation_items : ""
  quotations ||--o{ quotation_versions : "immutable (restrict)"
  quotation_items }o--o| commercial_tax_rates : "approved rates only"
  contracts ||--o{ contract_milestones : ""
  contracts ||--o{ contract_events : "append-only"
  commercial_documents ||--o{ commercial_document_versions : "immutable files (restrict)"
  proposal_versions }o--o| commercial_document_versions : "PDF"
  quotation_versions }o--o| commercial_document_versions : "PDF"
  communications ||--o{ communication_attachments : ""
  communication_attachments }o--|| commercial_document_versions : "cleared only"
  communication_templates ||--o{ communications : ""
  crm_tasks }o--o| commercial_opportunities : "taskable (morph)"
  procurement_deadlines }o--o| crm_tasks : "deadlineable (morph): tasks, contracts, milestones, proposals, partnerships"
  users ||--o{ notifications : ""
  users ||--o{ notification_preferences : ""
```

**Sensitive data:** contact names, emails and phone numbers are personal data. They are redacted in the audit log, erasable through `CrmPrivacy::erase()` (blocked under legal hold), and exportable for subject-access requests. Suppressions store only an HMAC of the address, so an opt-out survives erasure. Commercial files live on the private `commercial_documents` disk (`storage/app/commercial-documents`, git-ignored), named by UUID, with SHA-256 checksums.

**Performance:** foreign keys, `stage`, `status`, `assigned_to`, `due_at` and `organisation_id` are indexed. Global search uses `ILIKE` on name, title and reference columns. Trigram (`pg_trgm`) indexes would speed this up, but creating an extension on the shared PostgreSQL server is an owner action (POSTGRESQL_HARDENING.md), so it's deferred.

## Sprint 6: Insights, SEO, marketing and analytics

Migrations `2026_12_31_000400` (Insights), `000500` (SEO) and `000600` (marketing and analytics). Up/down/up tested.

| Table | Purpose | Notes |
|---|---|---|
| `authors` | Article authors (people or the organisation) | Verified and public flags; editing clears verification |
| `topics` | Content pillars | `display_order`, `is_active` |
| `articles` | Working copy of an article | `live_version_id`, `approved_version_id`, unique `live_slug`, status, schedule (UTC), `is_fixture` |
| `article_topic` | Article ↔ topic | Cascade on delete |
| `article_relations` | Morph links to services, industries, case studies, articles | `sort_order` |
| `article_versions` | Immutable approved snapshots | Restrict on delete; model refuses updates and deletes |
| `article_events` | Append-only editorial history | |
| `seo_redirects` | 301/302/307/308 and 410 records | Unique source; `origin` manual, legacy or automatic; legacy rows inactive |
| `seo_social_images` | Default sharing image per page type | Unique `page_type` |
| `seo_metadata` (+2 columns) | `review_on`, `sitemap_include` | Existing morph table |
| `marketing_campaigns` (+ service and industry pivots) | Campaigns | Planned `budget` as `numeric(15,2)` + currency (never actual spend) |
| `landing_pages` | Campaign landing pages | Validated JSON content; `indexable` |
| `newsletter_subscribers` | Double opt-in subscribers | Consent evidence; token **hashes**; encrypted manage token |
| `subscription_events` | Subscriber history | |
| `audience_segments` | Transparent audience rules | Topics, sources, campaigns only |
| `email_campaigns`, `email_campaign_recipients` | Campaigns and per-recipient state | Unique (campaign, subscriber); frozen `audience_snapshot` |
| `email_delivery_events` | SES events | Unique `provider_event_id` |
| `analytics_events` | Raw first-party events | No identifiers; unique `dedupe_key` for conversions; pruned after 30 days |
| `analytics_daily` | Daily aggregates | Unique by day, event, path, source, medium, campaign, `is_fixture` |
| `enquiries` (+4), `leads` (+2), `commercial_opportunities` (+2) | Attribution | `marketing_campaign_id`, `channel`, enquiry `landing_page_id` and `attribution` JSON |

No PostgreSQL extensions were enabled (pg_trgm still needs authorisation).
