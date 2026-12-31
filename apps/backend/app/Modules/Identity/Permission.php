<?php

namespace App\Modules\Identity;

/**
 * The permissions that exist in the platform.
 *
 * Only implemented features have permissions. Later modules (marketing and so on) add their own
 * permissions when they are built.
 * See docs/security/ACCESS_CONTROL.md.
 */
enum Permission: string
{
    case DashboardView = 'dashboard.view';

    case UsersView = 'users.view';
    case UsersCreate = 'users.create';
    case UsersUpdate = 'users.update';
    case UsersDeactivate = 'users.deactivate';

    case RolesView = 'roles.view';
    case RolesManage = 'roles.manage';

    case SettingsView = 'settings.view';
    case SettingsUpdate = 'settings.update';
    /** Lets a user mark company facts as verified and publish them. Kept separate from editing on purpose. */
    case SettingsVerify = 'settings.verify';

    case NavigationView = 'navigation.view';
    case NavigationManage = 'navigation.manage';

    case PagesView = 'pages.view';
    case PagesCreate = 'pages.create';
    case PagesUpdate = 'pages.update';
    case PagesPublish = 'pages.publish';
    case PagesDelete = 'pages.delete';

    case AuditLogsView = 'audit_logs.view';

    // Sprint 2: Services, Media, Enquiries
    case ServicesView = 'services.view';
    case ServicesManage = 'services.manage';

    case MediaView = 'media.view';
    case MediaManage = 'media.manage';

    /** Enquiries contain personal data: only roles that respond to them get these. */
    case EnquiriesView = 'enquiries.view';
    case EnquiriesUpdate = 'enquiries.update';
    /** Erasure of an enquiry (e.g. a data-subject deletion request). */
    case EnquiriesDelete = 'enquiries.delete';

    // Sprint 3: Portfolio (projects, case studies, products, technologies) and industries.
    // The workflow steps are deliberately separate permissions (spec §32).
    case PortfolioView = 'portfolio.view';
    case PortfolioCreate = 'portfolio.create';
    case PortfolioUpdate = 'portfolio.update';
    /** Submit for review and return for revision. */
    case PortfolioReview = 'portfolio.review';
    /** Approve claims (records the reviewer, date and an approval fingerprint). */
    case PortfolioApprove = 'portfolio.approve';
    case PortfolioPublish = 'portfolio.publish';
    case PortfolioArchive = 'portfolio.archive';
    /** Private verification evidence (repositories, confirmations, client approvals). */
    case PortfolioEvidence = 'portfolio.evidence';

    case IndustriesView = 'industries.view';
    case IndustriesManage = 'industries.manage';

    // Sprint 4: Procurement. Approval, verification and publication are separate from editing
    // (spec §35), and none of these is granted to Content Managers.
    case ProcurementView = 'procurement.view';
    /** Registrations, credentials, insurance, readiness and compliance topics (editing). */
    case ProcurementManage = 'procurement.manage';
    /** Verify registrations, credentials and insurance; approve public disclosure and compliance topics. */
    case ProcurementVerify = 'procurement.verify';
    case OpportunitiesView = 'procurement.opportunities.view';
    case OpportunitiesManage = 'procurement.opportunities.manage';
    /** Record go/no-go decisions, submissions and awards. */
    case OpportunitiesDecide = 'procurement.opportunities.decide';
    case DocumentsView = 'procurement.documents.view';
    /** Create documents, upload versions, submit them for approval. */
    case DocumentsManage = 'procurement.documents.manage';
    /** Record the security review that releases an upload from quarantine. */
    case DocumentsSecurityReview = 'procurement.documents.security_review';
    case DocumentsApprove = 'procurement.documents.approve';
    /** Publish, withdraw and archive approved versions. */
    case DocumentsPublish = 'procurement.documents.publish';
    /** Download restricted and internal files in the admin panel. */
    case DocumentsRestricted = 'procurement.documents.restricted';
    /** Document requests contain personal data. */
    case RequestsView = 'procurement.requests.view';
    /** Approve, decline and revoke document access. */
    case RequestsDecide = 'procurement.requests.decide';
    case CapabilitiesGenerate = 'procurement.capabilities.generate';
    case CapabilitiesApprove = 'procurement.capabilities.approve';
    case CapabilitiesPublish = 'procurement.capabilities.publish';

    // Sprint 5: Business Development (CRM). Explicit permissions per action (spec §35); none
    // are granted to Content Managers, and approval, assignment, export and confidential access
    // are separate from editing.
    case CrmOrganisationsView = 'crm.organisations.view';
    case CrmOrganisationsManage = 'crm.organisations.manage';
    case CrmOrganisationsArchive = 'crm.organisations.archive';
    /** Merge duplicate organisations or contacts. */
    case CrmRecordsMerge = 'crm.records.merge';
    case CrmContactsView = 'crm.contacts.view';
    case CrmContactsManage = 'crm.contacts.manage';
    /** Erase a contact's personal data, record suppressions and legal holds. */
    case CrmContactsPrivacy = 'crm.contacts.privacy';
    case CrmLeadsView = 'crm.leads.view';
    case CrmLeadsManage = 'crm.leads.manage';
    case CrmLeadsAssign = 'crm.leads.assign';
    /** Convert enquiries and leads into CRM records. */
    case CrmLeadsConvert = 'crm.leads.convert';
    case CrmOpportunitiesView = 'crm.opportunities.view';
    case CrmOpportunitiesManage = 'crm.opportunities.manage';
    case CrmOpportunitiesAssign = 'crm.opportunities.assign';
    /** Record the final qualification decision. */
    case CrmOpportunitiesQualify = 'crm.opportunities.qualify';
    /** Close opportunities as won, lost or withdrawn. */
    case CrmOpportunitiesClose = 'crm.opportunities.close';
    case CrmActivitiesView = 'crm.activities.view';
    case CrmActivitiesManage = 'crm.activities.manage';
    case CrmActivitiesConfidential = 'crm.activities.confidential';
    /** See everyone's tasks (everyone always sees their own). */
    case CrmTasksViewAll = 'crm.tasks.view_all';
    case CrmTasksManage = 'crm.tasks.manage';
    case CrmCommunicationsView = 'crm.communications.view';
    case CrmCommunicationsManage = 'crm.communications.manage';
    /** Review and queue an outgoing email for delivery. */
    case CrmCommunicationsSend = 'crm.communications.send';
    case CrmTemplatesManage = 'crm.templates.manage';
    case PartnershipsView = 'partnerships.view';
    case PartnershipsManage = 'partnerships.manage';
    /** Record the approval and evidence that makes a partnership active. */
    case PartnershipsApprove = 'partnerships.approve';

    // Sprint 5: Commercial management.
    /** See monetary values (estimates, quotes, contract values, forecasts). */
    case CommercialFinancialsView = 'commercial.financials.view';
    case ProposalsView = 'commercial.proposals.view';
    case ProposalsManage = 'commercial.proposals.manage';
    case ProposalsApprove = 'commercial.proposals.approve';
    /** Record submission, negotiation, acceptance, rejection and withdrawal. */
    case ProposalsSubmit = 'commercial.proposals.submit';
    case QuotationsView = 'commercial.quotations.view';
    case QuotationsManage = 'commercial.quotations.manage';
    case QuotationsApprove = 'commercial.quotations.approve';
    /** Configure and approve tax rates (no tax is assumed). */
    case TaxRatesApprove = 'commercial.tax_rates.approve';
    case ContractsView = 'commercial.contracts.view';
    case ContractsManage = 'commercial.contracts.manage';
    /** Confirm execution (with evidence), termination and completion. */
    case ContractsExecute = 'commercial.contracts.execute';
    case CommercialDocumentsView = 'commercial.documents.view';
    case CommercialDocumentsManage = 'commercial.documents.manage';
    /** Download confidential commercial documents. */
    case CommercialDocumentsConfidential = 'commercial.documents.confidential';
    case CommercialDocumentsSecurityReview = 'commercial.documents.security_review';

    // Sprint 5: Reports and governance.
    case ReportsView = 'reports.view';
    case ReportsExport = 'reports.export';
    /** Change approval separation (four-eyes) policies. */
    case ApprovalPoliciesManage = 'approvals.policies.manage';

    // Sprint 6: Insights (editorial).
    case InsightsView = 'insights.view';
    case InsightsCreate = 'insights.create';
    case InsightsEdit = 'insights.edit';
    case InsightsReview = 'insights.review';
    case InsightsApprove = 'insights.approve';
    case InsightsPublish = 'insights.publish';
    case AuthorsManage = 'insights.authors.manage';
    case TopicsManage = 'insights.topics.manage';

    // Sprint 6: Marketing.
    case CampaignsView = 'marketing.campaigns.view';
    case CampaignsManage = 'marketing.campaigns.manage';
    case CampaignsApprove = 'marketing.campaigns.approve';
    case LandingPagesManage = 'marketing.landing_pages.manage';
    case EmailCampaignsManage = 'marketing.email.manage';
    case EmailCampaignsApprove = 'marketing.email.approve';
    /** Send approved marketing email to real recipients (campaign execution). */
    case EmailCampaignsSend = 'marketing.email.send';
    case SubscribersView = 'marketing.subscribers.view';
    case SubscribersExport = 'marketing.subscribers.export';
    case SuppressionsManage = 'marketing.suppressions.manage';
    case AnalyticsView = 'marketing.analytics.view';

    // Sprint 6: SEO.
    case SeoManage = 'seo.manage';
    case RedirectsManage = 'seo.redirects.manage';

    public function label(): string
    {
        return match ($this) {
            self::DashboardView => 'View dashboard',
            self::UsersView => 'View administrators',
            self::UsersCreate => 'Create administrators',
            self::UsersUpdate => 'Edit administrators',
            self::UsersDeactivate => 'Activate or deactivate administrators',
            self::RolesView => 'View roles',
            self::RolesManage => 'Manage roles and their permissions',
            self::SettingsView => 'View company settings',
            self::SettingsUpdate => 'Edit company settings',
            self::SettingsVerify => 'Verify and publish company information',
            self::NavigationView => 'View navigation',
            self::NavigationManage => 'Manage navigation',
            self::PagesView => 'View pages',
            self::PagesCreate => 'Create pages',
            self::PagesUpdate => 'Edit pages',
            self::PagesPublish => 'Publish and unpublish pages',
            self::PagesDelete => 'Delete pages',
            self::AuditLogsView => 'View audit logs',
            self::ServicesView => 'View services',
            self::ServicesManage => 'Create, edit and publish services',
            self::MediaView => 'View the media library',
            self::MediaManage => 'Upload and edit media',
            self::EnquiriesView => 'View enquiries (personal data)',
            self::EnquiriesUpdate => 'Update, assign and annotate enquiries',
            self::EnquiriesDelete => 'Erase enquiries',
            self::PortfolioView => 'View projects, case studies, products and technologies',
            self::PortfolioCreate => 'Create portfolio records',
            self::PortfolioUpdate => 'Edit portfolio records',
            self::PortfolioReview => 'Submit portfolio records for review and return them for revision',
            self::PortfolioApprove => 'Approve portfolio claims',
            self::PortfolioPublish => 'Publish and unpublish approved portfolio records',
            self::PortfolioArchive => 'Archive and restore portfolio records',
            self::PortfolioEvidence => 'View and manage private project evidence',
            self::IndustriesView => 'View industry pages',
            self::IndustriesManage => 'Create, edit and publish industry pages',
            self::ProcurementView => 'View the procurement centre',
            self::ProcurementManage => 'Manage registrations, credentials, insurance, readiness and compliance topics',
            self::ProcurementVerify => 'Verify supplier records and approve their public disclosure',
            self::OpportunitiesView => 'View tender opportunities',
            self::OpportunitiesManage => 'Create and update tender opportunities',
            self::OpportunitiesDecide => 'Record go/no-go decisions, submissions and awards',
            self::DocumentsView => 'View the procurement document library',
            self::DocumentsManage => 'Create procurement documents and upload versions',
            self::DocumentsSecurityReview => 'Record security reviews of uploaded documents',
            self::DocumentsApprove => 'Approve procurement document versions',
            self::DocumentsPublish => 'Publish, withdraw and archive procurement documents',
            self::DocumentsRestricted => 'Download restricted and internal procurement files',
            self::RequestsView => 'View document requests (personal data)',
            self::RequestsDecide => 'Approve, decline and revoke document access',
            self::CapabilitiesGenerate => 'Prepare and generate capability statements',
            self::CapabilitiesApprove => 'Approve capability statements',
            self::CapabilitiesPublish => 'Publish and withdraw capability statements',
            self::CrmOrganisationsView => 'View organisations',
            self::CrmOrganisationsManage => 'Create and edit organisations',
            self::CrmOrganisationsArchive => 'Archive and restore organisations',
            self::CrmRecordsMerge => 'Merge duplicate organisations and contacts',
            self::CrmContactsView => 'View contacts (personal data)',
            self::CrmContactsManage => 'Create and edit contacts',
            self::CrmContactsPrivacy => 'Erase contacts, manage suppressions and legal holds',
            self::CrmLeadsView => 'View leads',
            self::CrmLeadsManage => 'Create and update leads',
            self::CrmLeadsAssign => 'Assign leads',
            self::CrmLeadsConvert => 'Convert enquiries and leads',
            self::CrmOpportunitiesView => 'View sales opportunities',
            self::CrmOpportunitiesManage => 'Create and update sales opportunities',
            self::CrmOpportunitiesAssign => 'Assign sales opportunities',
            self::CrmOpportunitiesQualify => 'Record qualification decisions',
            self::CrmOpportunitiesClose => 'Close opportunities as won, lost or withdrawn',
            self::CrmActivitiesView => 'View activities',
            self::CrmActivitiesManage => 'Record activities',
            self::CrmActivitiesConfidential => 'View confidential activities',
            self::CrmTasksViewAll => 'View all tasks',
            self::CrmTasksManage => 'Create and assign tasks',
            self::CrmCommunicationsView => 'View communication history',
            self::CrmCommunicationsManage => 'Record and draft communications',
            self::CrmCommunicationsSend => 'Review and queue outgoing emails',
            self::CrmTemplatesManage => 'Edit email templates',
            self::PartnershipsView => 'View partnerships',
            self::PartnershipsManage => 'Manage partnerships',
            self::PartnershipsApprove => 'Approve active partnerships',
            self::CommercialFinancialsView => 'View commercial values and forecasts',
            self::ProposalsView => 'View proposals',
            self::ProposalsManage => 'Prepare proposals',
            self::ProposalsApprove => 'Approve proposals',
            self::ProposalsSubmit => 'Record proposal submissions and outcomes',
            self::QuotationsView => 'View quotations',
            self::QuotationsManage => 'Prepare quotations',
            self::QuotationsApprove => 'Approve quotations',
            self::TaxRatesApprove => 'Configure and approve tax rates',
            self::ContractsView => 'View contracts',
            self::ContractsManage => 'Register and edit contracts',
            self::ContractsExecute => 'Confirm contract execution and closure',
            self::CommercialDocumentsView => 'View commercial documents',
            self::CommercialDocumentsManage => 'Upload commercial documents',
            self::CommercialDocumentsConfidential => 'Download confidential commercial documents',
            self::CommercialDocumentsSecurityReview => 'Record security reviews of commercial uploads',
            self::ReportsView => 'View business development reports',
            self::ReportsExport => 'Export reports to CSV',
            self::ApprovalPoliciesManage => 'Change approval separation policies',
            self::InsightsView => 'View Insights articles, including drafts',
            self::InsightsCreate => 'Create articles',
            self::InsightsEdit => 'Edit articles',
            self::InsightsReview => 'Review articles and return them for revision',
            self::InsightsApprove => 'Approve articles for publication',
            self::InsightsPublish => 'Publish, schedule and withdraw articles',
            self::AuthorsManage => 'Manage and verify authors',
            self::TopicsManage => 'Manage topics',
            self::CampaignsView => 'View marketing campaigns and landing pages',
            self::CampaignsManage => 'Prepare marketing campaigns',
            self::CampaignsApprove => 'Approve marketing campaigns and landing pages',
            self::LandingPagesManage => 'Edit campaign landing pages',
            self::EmailCampaignsManage => 'Prepare email campaigns and send authorised tests',
            self::EmailCampaignsApprove => 'Approve email campaigns',
            self::EmailCampaignsSend => 'Send approved email campaigns to subscribers',
            self::SubscribersView => 'View newsletter subscribers',
            self::SubscribersExport => 'Export newsletter subscribers',
            self::SuppressionsManage => 'Manage marketing suppressions',
            self::AnalyticsView => 'View website analytics and marketing reports',
            self::SeoManage => 'Manage SEO metadata, sitemap and social images',
            self::RedirectsManage => 'Manage redirects',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $p) => $p->value, self::cases());
    }
}
