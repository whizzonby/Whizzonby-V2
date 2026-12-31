<?php

namespace App\Modules\Identity;

/**
 * The permissions that exist in the platform.
 *
 * Only implemented features have permissions. Later modules (CRM and so on) add their own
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
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $p) => $p->value, self::cases());
    }
}
