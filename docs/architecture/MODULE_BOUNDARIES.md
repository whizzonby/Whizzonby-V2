# Module Boundaries

Backend modules live in `apps/backend/app/Modules/<Module>/` with `Models/`, `Policies/` and module services. Filament screens (`app/Filament`) and HTTP controllers (`app/Http`) are thin adapters that call into modules.

**Rules**
1. A module owns its tables. Other modules read them through the owning module's models or services, never with raw queries.
2. Permissions are declared in `App\Modules\Identity\Permission` **only when the feature exists**.
3. Every model that administrators can change uses `Auditable`.
4. Public exposure always goes through a dedicated read model (`PublicSettings`, `PublicNavigation`) that applies the publish rules. Controllers never serialise Eloquent models directly.

## Implemented in Sprint 1

| Module | Contents | Admin screens | Public API |
|---|---|---|---|
| **Identity** | `User`, `Permission` enum, `Role` enum, policies, `whizzonby:create-admin` | Administrators, Roles & permissions, Profile (MFA) | none |
| **Settings** | `SiteSetting`, `SocialLink`, `SettingsRegistry`, `PublicSettings` | Branding, Company Information, Contact Details, Legal Information, Social Links | `GET /api/v1/site/settings` |
| **Content** | `Page`, `SeoMetadata`, `MediaAsset` (records only), `NavigationMenu`, `NavigationItem`, `PublicNavigation` | Pages, Navigation | `GET /api/v1/site/navigation` |
| **Audit** | `AuditLog`, `AuditLogger`, `Auditable`, `RecordSecurityEvents` | Audit Logs (read-only), dashboard activity | none |
| *(platform)* | `HealthController`, `AssignRequestId`, `SecurityHeaders`, `ApiResponse` | Dashboard | `GET /api/v1/health` |

## Future modules: how they plug in

| Module (sprint) | New tables | Permissions to add | Admin group | Public surface |
|---|---|---|---|---|
| **Enquiries** (2) | `enquiries` | `enquiries.view/manage` | Business Development | `POST /api/v1/enquiries` (rate limited, consent captured) |
| ~~Procurement / Documents~~ (4) | *Implemented in Sprint 4: see below.* | | | |
| **Business Development (CRM)** (5+) | `organisations`, `contacts`, `opportunities` (stages: new, qualified, discovery, proposal prep, submitted, negotiation, won, lost), `follow_ups`, `notes` | `crm.*` | Business Development | none (internal only) |
| **Marketing / Insights** | `articles`, `newsletter_subscribers` (double opt-in) | `articles.*`, `marketing.*` | Marketing | `GET /api/v1/articles` |
| **Analytics** | aggregated, privacy-conscious only, **after** consent management | `analytics.view` | Analytics | none |
| **SEO** | `redirects` | `seo.*` | SEO | Next.js `redirects()` loaded from the API at build/runtime |

Navigation groups in `AdminPanelProvider` are only registered for implemented features. A future sprint adds its group in the same change that adds its first screen.

## Implemented in Sprints 2–3

| Module | Contents | Admin screens | Public API |
|---|---|---|---|
| **Content** (2) | `Service`, `Page` sections, `MediaAsset` uploads, `HtmlSanitizer`, `SvgSanitizer` (3), `MediaUploader`, `PublicContent` | Services, Pages, Navigation, Media library | services, pages, sitemap |
| **Enquiries** (2) | `Enquiry`, `EnquiryNote`, `EnquiryService` (context links, 3), jobs, mail | Enquiries, dashboard widgets | `POST /api/v1/enquiries` |
| **Portfolio** (3) | `PortfolioRecord` base (`Project`, `CaseStudy`, `Product`), `ProjectMedia`, `ProjectEvidence`, `Technology`, `Industry`, `ContentApproval`, `PreviewToken`; `PublicationWorkflow`, `PublicPortfolio`, `PortfolioPresenter`, `PortfolioPreview`, `ExternalUrl`; `portfolio:fixtures` | Portfolio → Projects (media, evidence, history), Case Studies, Products, Technologies; Website Management → Industries | projects, case-studies, products, industries, preview |

Cross-module reads in Sprint 3: Enquiries reads `PublicPortfolio::exists()` to validate context; Content's `PublicNavigation` asks `PublicPortfolio` whether portfolio routes have content. Neither queries Portfolio tables directly.

## Implemented in Sprint 4

| Module | Contents | Admin screens | Public API |
|---|---|---|---|
| **Procurement** | Models: `ProcurementDocument`, `DocumentVersion`, `DocumentApproval`, `DocumentRequest`, `AccessGrant`, `DocumentDownload`, `SupplierRegistration`, `SupplierCredential`, `InsurancePolicy`, `ReadinessRequirement`, `ComplianceTopic`, `CapabilityStatementTemplate`, `CapabilityStatement`, `CapabilityStatementVersion`, `Opportunity`, `OpportunityStatusChange`, `QualificationCheck`, `OpportunityRequirement`, `Deadline`, `Reminder`, `EnquiryProcurementDetail`. Services: `DocumentStorage`, `DocumentWorkflow`, `DocumentRequestService`, `AccessService`, `CapabilityStatements` + `Pdf\PdfRenderer`, `OpportunityWorkflow`, `DeadlineSync`, `ReminderEngine`, `Readiness`, `PublicProcurement`, `ProcurementMessages`. Commands: `procurement:reminders`, `procurement:refresh`, `procurement:prune`, `procurement:fixtures`, `procurement:sample-statements` | Procurement → Overview, Opportunities (requirements, qualification, deadlines, history), Procurement Enquiries, Document Requests (access grants), Document Library (versions, approvals), Capability Statements (versions, PDF preview), Supplier Registrations, Certifications & Credentials, Insurance, Readiness Checklist, Deadlines & Reminders, Compliance Statements | `GET /api/v1/procurement/{overview,profile,capabilities,documents,documents/{slug},compliance}`, `GET documents/{slug}/file` (public documents only), `POST procurement/enquiries`, `POST procurement/document-requests`, access-link endpoints (internal token only) |

**Cross-module reads in Sprint 4**, always through the owning module's public read models:
- **Procurement → Settings:** company facts come only from `PublicSettings` (verified and published). The supplier profile keeps no copy of company information.
- **Procurement → Content / Portfolio:** service descriptions from `PublicContent`, industries and approved projects from `PublicPortfolio`. Unpublished or unapproved items are never selected.
- **Procurement → Enquiries:** procurement enquiries are submitted through `EnquiryService::submit()` with a callback that stores `EnquiryProcurementDetail` in the same transaction (ADR-030).
- **Content → Procurement:** `PublicNavigation` asks `PublicProcurement::overview()` which procurement pages have content.
- **Identity:** a separate permission family, `procurement.*`. Confidential evidence and restricted files need `procurement.documents.restricted` or `procurement.manage`, which content roles never hold.

**Sprint 5 (CRM) boundary:** the CRM module will own `organisations`, `contacts`, activities and tasks. Procurement keeps opportunities, requirements and documents, and gains nullable references to CRM organisations and contacts. Procurement never writes CRM tables, and the CRM reads opportunities through a Procurement read model.
