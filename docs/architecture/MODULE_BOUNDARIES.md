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

## Implemented in Sprint 5

| Module | Contents | Admin screens | Public API |
|---|---|---|---|
| **BusinessDevelopment** | Models: `Organisation`, `Contact`, `Suppression`, `Lead`, `LeadStatusChange`, `CommercialOpportunity`, `OpportunityStageChange`, `QualificationItem`, `Partnership`, `Activity`, `CrmTask`, `CommunicationTemplate`, `Communication`. Services: `LeadWorkflow`, `PipelineWorkflow`, `EnquiryConversion`, `DuplicateDetector`, `RecordMerger`, `RecordReferences`, `CrmPrivacy`, `TaskService`, `CrmNotifications`, `PartnershipWorkflow`, `TemplateRenderer`, `CommunicationService`, `ProcurementLink`, `Reporting\{Forecasts,Reports,CsvExport}`. Commands: `crm:refresh`, `crm:fixtures` | Business Development (Overview, Enquiries, Organisations, Contacts, Leads, Sales Pipeline, Pipeline board, Activities, Tasks & Follow-ups, Follow-up calendar, Communication History, Email Templates), Partnerships (Partner Organisations, Collaboration Opportunities), Reports | **None** (ADR-045) |
| **Commercial** | Models: `CommercialDocument`, `CommercialDocumentVersion`, `TaxRate`, `Proposal`, `ProposalVersion`, `ProposalEvent`, `Quotation`, `QuotationItem`, `QuotationVersion`, `Contract`, `ContractMilestone`, `ContractEvent`. Services: `Money`, `QuotationCalculator`, `CommercialDocuments`, `CommercialPdf`, `ProposalWorkflow`, `QuotationWorkflow`, `ContractWorkflow`. Command: `commercial:sample-pdfs` | Commercial Management (Proposals, Quotations, Contracts, Commercial Documents, Tax Rates) | **None** |
| **Notifications** | `NotificationType`, `NotificationPreference`, `NotificationCentre`, `Remindable`, `InternalNotificationMail` | Admin bell; Administration → My notifications | None |
| **Files** | `PdfInspector`, `Scanning\{FileScanner, ScanResult, UnavailableScanner, ClamdScanner, ClamscanScanner}` | (used by Procurement and Commercial uploads) | None |
| **Identity (additions)** | `Approvals\{ApprovalDomain, ApprovalPolicy, ApprovalPolicies}` | Administration → Approval Policies | None |

**Cross-module rules in Sprint 5**
- **Enquiries → BusinessDevelopment:** by event only. `EnquiryService::submit()` dispatches `EnquiryReceived`; the CRM listens (new-enquiry notification). Enquiries never imports CRM classes. Conversion (`EnquiryConversion`) reads the enquiry and leaves it unchanged apart from New → Under review.
- **Procurement ↔ BusinessDevelopment:** Procurement stores `organisation_id` and `contact_id` as plain ids, with no relations (ADR-042). `ProcurementLink` creates the linked commercial opportunity once a tender has a go decision. Procurement never writes CRM tables.
- **BusinessDevelopment ↔ Commercial:** Commercial records point to opportunities and organisations. The CRM reads commercial records only through `RecordReferences` or read-only queries (for example "won" requires an executed contract or evidence), so there is no cycle.
- **Commercial → Settings / Portfolio:** company facts only from verified settings, and proposals may reference only approved, published projects.
- **Shared deadline engine:** CRM tasks, contracts, milestones, proposals and partnerships register deadlines through `Procurement\DeadlineSync::sync()` and receive reminders through `NotificationCentre` (ADR-041).
- **Filament layer** (`app/Filament/Crm`) is the only place that combines modules in one screen (conversion action, tender link action, dashboards).

## Sprint 6 modules

| Module | Owns | Depends on | Must not |
|---|---|---|---|
| `Insights` | Authors, topics, articles, versions, events, `PublicInsights`, scheduled publication | Content (media, SEO metadata, cache version), Identity (approvals) | Expose drafts; read marketing data |
| `Seo` | Redirects, social images, `SeoAudit`, legacy redirect import | Content routes (`PublicRoutes`), Insights events (slug changes) | Redirect off-site |
| `Marketing` | Campaigns, landing pages, newsletter, segments, email campaigns, delivery events, attribution, reports | Insights (article cards), Content, Analytics, BusinessDevelopment through events only | Read CRM records into public output |
| `Analytics` | Events, aggregation, sanitisers | Nothing (leaf module) | Store identifiers |

Cross-module links use events: `MarketingSuppressed` (BD → Marketing), `NewsletterConsentChanged` (Marketing → BD), `ArticleSlugChanged` (Insights → Seo), enquiry received (Enquiries → Marketing conversion). `PublicRouteProvider` implementations (Content, Portfolio, Insights, Seo, Marketing) feed the route manifest without the Content module knowing about the others.
