# Access Control

Source of truth: `App\Modules\Identity\Permission` (permissions) and `App\Modules\Identity\Role` (built-in roles and their default permissions). Synced to the database by `RolesAndPermissionsSeeder` (safe to re-run).

## Permissions that exist (Sprints 1–3)

Only permissions for implemented features are defined.

| Permission | Meaning |
|---|---|
| `dashboard.view` | View the dashboard |
| `users.view` / `users.create` / `users.update` / `users.deactivate` | Administrator accounts |
| `roles.view` / `roles.manage` | Roles and their permissions |
| `settings.view` / `settings.update` | Company, branding, contact, legal and social settings |
| `settings.verify` | **Mark facts as verified and publish them** (kept separate on purpose) |
| `navigation.view` / `navigation.manage` | Header and footer navigation |
| `pages.view` / `pages.create` / `pages.update` / `pages.publish` / `pages.delete` | Page records |
| `audit_logs.view` | Read the audit trail |
| `services.view` / `services.manage` | Service pages (Sprint 2) |
| `media.view` / `media.manage` | Media library (Sprint 2) |
| `enquiries.view` | Read enquiries, **including personal data** (Sprint 2) |
| `enquiries.update` | Change status, assign, add internal notes (Sprint 2) |
| `enquiries.delete` | Erase an enquiry's personal data (data-subject requests) (Sprint 2) |
| `portfolio.view` | View projects, case studies, products, technologies (not evidence) (Sprint 3) |
| `portfolio.create` / `portfolio.update` | Create and edit portfolio records and technologies (Sprint 3) |
| `portfolio.review` | Submit for review; return for revision (Sprint 3) |
| `portfolio.approve` | **Approve claims** (records reviewer, date, fingerprint) (Sprint 3) |
| `portfolio.publish` | Publish and unpublish approved records (Sprint 3) |
| `portfolio.archive` | Archive and restore; delete drafts (Sprint 3) |
| `portfolio.evidence` | View and manage **private evidence** (Sprint 3) |
| `industries.view` / `industries.manage` | Industry pages (Sprint 3) |

## Role matrix

✔ = granted by default. Roles other than Super Administrator can be adjusted in **Administration → Roles & permissions** (changes are audited).

| Permission | Super Admin | Admin | Content Mgr | BD Mgr | Procurement Mgr | Marketing Mgr | Viewer |
|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| dashboard.view | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |
| users.view/create/update/deactivate | ✔ | ✔ | | | | | |
| roles.view | ✔ | ✔ | | | | | |
| roles.manage | ✔ | | | | | | |
| settings.view | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |
| settings.update | ✔ | ✔ | | | | | |
| settings.verify | ✔ | ✔ | | | | | |
| navigation.view | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |
| navigation.manage | ✔ | ✔ | ✔ | | | | |
| pages.view | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |
| pages.create/update/publish | ✔ | ✔ | ✔ | | | | |
| pages.delete | ✔ | ✔ | | | | | |
| audit_logs.view | ✔ | ✔ | | | | | |
| services.view | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |
| services.manage | ✔ | ✔ | ✔ | | | | |
| media.view | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |
| media.manage | ✔ | ✔ | ✔ | | | | |
| enquiries.view/update | ✔ | ✔ | | ✔ | ✔ | | |
| enquiries.delete | ✔ | ✔ | | | | | |
| portfolio.view | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |
| portfolio.create/update/review | ✔ | ✔ | ✔ | | | | |
| portfolio.approve | ✔ | ✔ | | | | | |
| portfolio.publish/archive | ✔ | ✔ | ✔ | | | | |
| portfolio.evidence | ✔ | ✔ | | ✔ | | | |
| industries.view | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ | ✔ |
| industries.manage | ✔ | ✔ | ✔ | | | | |

Enquiries contain personal data, so they are granted only to roles that handle them (Business Development and Procurement Managers); Content and Marketing Managers and Viewers can't see them. Marketing Managers remain read-only until their module exists. `RolesAndPermissionsSeeder` grants newly introduced permissions to existing built-in roles without removing customisations. Each future module adds its permissions and grants them in `Role::defaultPermissions()`.

## Structural rules (apply to everyone, including Super Administrators)

- Audit logs can't be created, edited or deleted through the application.
- Accounts are never deleted, only deactivated (which keeps audit history intact).
- Nobody can deactivate their own account or change their own roles.
- Only Super Administrators can edit, deactivate or reset MFA for a Super Administrator.
- Administrators can assign any role **except** Administrator and Super Administrator.
- The Super Administrator role's permissions are fixed in code. Built-in roles can't be deleted, and custom roles can only be deleted when unassigned.
- An account with no role, or one that is deactivated, can't enter the panel.
- MFA reset (lost device) is a Super Administrator action, with confirmation, and is audited (`auth.mfa_reset`).

## Enforcement layers

1. **Navigation and UI:** Filament hides resources and actions via policies.
2. **Policies:** every route and action is checked server-side (`AuthorisationTest` iterates every role against every protected route).
3. **Model guards:** publishing and verification are blocked in `saving` hooks even if the UI is bypassed.
4. **Transactional re-checks:** role assignments are re-validated after save, inside the panel's DB transaction.

## Sprint 3 structural rules

- Publication status changes only through `PublicationWorkflow`; every step checks its own permission server-side (not only hidden buttons). Tested, including direct model and database bypass attempts.
- Approving claims (`portfolio.approve`) is separate from publishing (`portfolio.publish`): a Content Manager can publish only what an Administrator has approved, and any change to approved claims sends the record back to Draft.
- Archived records are read-only until restored; published records can't be deleted (unpublish or archive first).
- Evidence is invisible (tab hidden, policy denied) to roles without `portfolio.evidence`.
- Preview links are issued only to signed-in users with `portfolio.view` and stop working when the issuer is deactivated.
