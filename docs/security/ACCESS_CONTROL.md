# Access Control

Source of truth: `App\Modules\Identity\Permission` (permissions) and `App\Modules\Identity\Role` (built-in roles and their default permissions). Synced to the database by `RolesAndPermissionsSeeder` (safe to re-run).

## Permissions that exist (Sprints 1–4)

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
| `procurement.view` | Procurement overview, supplier records, readiness, capability statements (Sprint 4) |
| `procurement.manage` | Edit registrations, credentials, insurance, readiness, compliance statements (Sprint 4) |
| `procurement.verify` | **Verify supplier records, approve their public display, approve compliance statements** (Sprint 4) |
| `procurement.opportunities.view` / `.manage` | Internal tender opportunity register, checklists, requirements, milestones (Sprint 4) |
| `procurement.opportunities.decide` | **Record go/no-go decisions, submissions and outcomes** (Sprint 4) |
| `procurement.documents.view` / `.manage` | Document library; create documents and upload versions; submit (Sprint 4) |
| `procurement.documents.security_review` | **Release uploads from quarantine** (record the manual security review) (Sprint 4) |
| `procurement.documents.approve` | **Approve document versions** (Sprint 4) |
| `procurement.documents.publish` | Publish, withdraw, archive versions; change document visibility (Sprint 4) |
| `procurement.documents.restricted` | Download on-request, internal and unpublished files in the admin (Sprint 4) |
| `procurement.requests.view` | Read document requests, **including personal data** (Sprint 4) |
| `procurement.requests.decide` | Approve, decline and revoke document access (Sprint 4) |
| `procurement.capabilities.generate` | Prepare capability statements, preview, submit, start revisions (Sprint 4) |
| `procurement.capabilities.approve` | **Approve statements (generates the frozen PDF)** (Sprint 4) |
| `procurement.capabilities.publish` | Publish and withdraw statements in the library (Sprint 4) |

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
| procurement.view | ✔ | ✔ | | ✔ | ✔ | | |
| procurement.manage | ✔ | ✔ | | | ✔ | | |
| procurement.verify | ✔ | ✔ | | | | | |
| procurement.opportunities.view/manage | ✔ | ✔ | | ✔ | ✔ | | |
| procurement.opportunities.decide | ✔ | ✔ | | | ✔ | | |
| procurement.documents.view | ✔ | ✔ | | ✔ | ✔ | | |
| procurement.documents.manage/publish/restricted | ✔ | ✔ | | | ✔ | | |
| procurement.documents.security_review/approve | ✔ | ✔ | | | | | |
| procurement.requests.view/decide | ✔ | ✔ | | | ✔ | | |
| procurement.capabilities.generate/publish | ✔ | ✔ | | | ✔ | | |
| procurement.capabilities.approve | ✔ | ✔ | | | | | |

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

## Sprint 4 structural rules (procurement)

- **Content Managers, Marketing Managers and Viewers have no procurement access** by default: procurement holds confidential evidence, insurance details and buyer personal data.
- **Approval is separate from preparation.** Procurement Managers prepare, submit and publish, but approving document versions, approving capability statements, verifying supplier records and releasing uploads from quarantine stay with Administrators.
- Document status, opportunity status and decisions, and capability statement status change only through their workflow services (`DocumentWorkflow`, `OpportunityWorkflow`, `CapabilityStatements`). Model hooks refuse any other change, even for a Super Administrator.
- Verification and public display of supplier records require `procurement.verify`, enforced in the model as well as the form. Changing a material field drops verification in the same save.
- Changing a document's visibility requires `procurement.documents.publish` (enforced in the model).
- Approval history, opportunity status history and generated capability statement versions are append-only.
- Records with history are archived, not deleted. Unverified supplier records may be deleted by managers.
- Restricted files are never served by a public route. Admin downloads check the permission per visibility and status; quarantined files are offered only to security reviewers.
- The role × route matrix test (`tests/Feature/Admin/AuthorisationTest.php`) covers every procurement admin page for all seven roles.

## Sprint 5 structural rules (CRM and commercial)

| Role | CRM | Commercial | Partnerships | Reports | Approval policies |
|---|---|---|---|---|---|
| Super Administrator / Administrator | all | all, including approve, execute contracts, approve tax rates, confidential documents | manage | view, export | Super Administrator only (`approvals.policies.manage`) |
| Business Development Manager | view, manage, assign, qualify, close, convert, send communications, manage templates, view all tasks | prepare and submit proposals and quotations, prepare contracts, view financials, confidential documents; **no** approval, contract execution, tax approval, merges or erasure | view, manage | view, export | no |
| Procurement Manager | view and manage organisations, contacts, leads, opportunities, activities, tasks (all, via `crm.tasks.manage`) and communication records; no sending | view financials; prepare and submit proposals; view quotations and contracts; manage non-confidential documents | view | view | no |
| Content Manager, Marketing Manager, Viewer | none | none | none | none | no |

- **Approval separation:** approving proposals, quotations and tax rates, and confirming contract execution, are separate permissions from preparing them. With four-eyes on (ADR-040) the author can't approve even with the permission.
- **Record level:** confidential activities are visible only to their author and holders of `crm.activities.confidential`. Without `crm.tasks.view_all` a user sees only tasks assigned to them, in lists, the calendar and global search. Confidential commercial documents need `commercial.documents.confidential`. Monetary values need `commercial.financials.view` everywhere (columns, dashboard, Kanban totals, forecast report).
- **Privacy actions** (opt-out, do-not-contact, legal hold, export, erase) need `crm.contacts.privacy`. Erasure is refused while a legal hold is set.
- **Exports** need `reports.export`, are audited with the report name and row count, and neutralise formula characters.
- **No public endpoints** exist for CRM or commercial data (ADR-045); a test checks the public route list.

## Sprint 6 permissions

New: `insights.view`, `insights.create`, `insights.edit`, `insights.review`, `insights.approve`, `insights.publish`, `insights.authors.manage`, `insights.topics.manage`, `marketing.campaigns.view`, `marketing.campaigns.manage`, `marketing.campaigns.approve`, `marketing.landing_pages.manage`, `marketing.email.manage`, `marketing.email.approve`, `marketing.email.send`, `marketing.subscribers.view`, `marketing.subscribers.export`, `marketing.suppressions.manage`, `marketing.analytics.view`, `seo.manage`, `seo.redirects.manage` (exact names in `App\Modules\Identity\Permission`).

- **Content Manager**: editorial permissions plus SEO.
- **Marketing Manager**: read-only base, editorial, campaigns, landing pages, email campaign drafting, subscriber view, analytics, SEO and redirects. **Not** sending, approving email campaigns, exporting subscribers or managing suppressions, and no access to confidential contracts or commercial documents.
- **Business Development Manager**: adds view access to Insights, campaigns and analytics.
- **Super Administrator**: everything. Sending and subscriber export are deliberately separate permissions.
