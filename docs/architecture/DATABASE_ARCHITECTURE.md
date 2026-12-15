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

Created by the sprint that needs them, never speculatively: `organisations`, `contacts`, `opportunities`, `follow_ups`, `proposals` (Business Development); `procurement_documents`, `document_requests`, `capability_statements` (Procurement); `projects`, `case_studies`, `technologies` (Portfolio); `articles`, `newsletter_subscribers` (Marketing); `redirects` (SEO). See [MODULE_BOUNDARIES.md](MODULE_BOUNDARIES.md).
