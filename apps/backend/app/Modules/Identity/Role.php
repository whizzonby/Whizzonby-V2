<?php

namespace App\Modules\Identity;

use App\Modules\Identity\Permission as P;

/**
 * The built-in administrative roles and the permissions each one gets by default.
 *
 * Super Administrator is granted every permission explicitly. There is deliberately no
 * Gate::before bypass, so structural rules in policies (audit logs are immutable, you can't
 * deactivate yourself) apply to everyone.
 * Roles whose business modules don't exist yet (Marketing) get read-only access for now.
 * Procurement (Sprint 4), CRM and commercial records (Sprint 5) are never part of the read-only
 * set: they hold confidential evidence, personal data and financial values.
 */
enum Role: string
{
    case SuperAdministrator = 'super-administrator';
    case Administrator = 'administrator';
    case ContentManager = 'content-manager';
    case BusinessDevelopmentManager = 'business-development-manager';
    case ProcurementManager = 'procurement-manager';
    case MarketingManager = 'marketing-manager';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdministrator => 'Super Administrator',
            self::Administrator => 'Administrator',
            self::ContentManager => 'Content Manager',
            self::BusinessDevelopmentManager => 'Business Development Manager',
            self::ProcurementManager => 'Procurement Manager',
            self::MarketingManager => 'Marketing Manager',
            self::Viewer => 'Viewer',
        };
    }

    /** @return list<P> */
    public function defaultPermissions(): array
    {
        // Read-only content access. Deliberately excludes enquiries (personal data).
        $readOnly = [P::DashboardView, P::SettingsView, P::NavigationView, P::PagesView, P::ServicesView, P::MediaView,
            P::PortfolioView, P::IndustriesView];
        $enquiries = [P::EnquiriesView, P::EnquiriesUpdate];
        // Sprint 6: preparing and publishing editorial content. Approval (insights.approve) and
        // author verification stay with Administrators (spec §49: approval distinct from editing).
        $editorial = [P::InsightsView, P::InsightsCreate, P::InsightsEdit, P::InsightsReview, P::InsightsPublish, P::TopicsManage];
        // Day-to-day CRM work (Sprint 5). Contacts are personal data: never in $readOnly.
        $crm = [P::CrmOrganisationsView, P::CrmOrganisationsManage, P::CrmContactsView, P::CrmContactsManage,
            P::CrmLeadsView, P::CrmLeadsManage, P::CrmLeadsConvert, P::CrmOpportunitiesView, P::CrmOpportunitiesManage,
            P::CrmActivitiesView, P::CrmActivitiesManage, P::CrmTasksManage, P::CrmCommunicationsView, P::CrmCommunicationsManage];
        // Preparing (not approving) commercial records, with access to values.
        $commercial = [P::CommercialFinancialsView, P::ProposalsView, P::ProposalsManage, P::QuotationsView, P::QuotationsManage,
            P::ContractsView, P::ContractsManage, P::CommercialDocumentsView, P::CommercialDocumentsManage, P::CommercialDocumentsConfidential];

        return match ($this) {
            self::SuperAdministrator => P::cases(),
            self::Administrator => array_values(array_filter(
                P::cases(),
                fn (P $p) => $p !== P::RolesManage,
            )),
            self::ContentManager => [
                P::DashboardView, P::SettingsView,
                P::NavigationView, P::NavigationManage,
                P::PagesView, P::PagesCreate, P::PagesUpdate, P::PagesPublish,
                P::ServicesView, P::ServicesManage,
                P::MediaView, P::MediaManage,
                // Content Managers prepare, submit and publish portfolio records, but approving
                // claims and reading private evidence stay with Administrators (spec §32).
                P::PortfolioView, P::PortfolioCreate, P::PortfolioUpdate, P::PortfolioReview,
                P::PortfolioPublish, P::PortfolioArchive,
                P::IndustriesView, P::IndustriesManage,
                ...$editorial, P::SeoManage,
            ],
            // Business Development runs the CRM and prepares commercial documents. Approving
            // proposals and quotations, confirming contract execution, approving tax rates and
            // active partnerships, erasing personal data and merging records stay with
            // Administrators (spec §35: approval distinct from editing).
            self::BusinessDevelopmentManager => [...$readOnly, ...$enquiries, P::PortfolioEvidence,
                P::ProcurementView, P::OpportunitiesView, P::OpportunitiesManage, P::DocumentsView,
                ...$crm, P::CrmLeadsAssign, P::CrmOpportunitiesAssign, P::CrmOpportunitiesQualify, P::CrmOpportunitiesClose,
                P::CrmCommunicationsSend, P::CrmTemplatesManage, P::CrmTasksViewAll,
                P::PartnershipsView, P::PartnershipsManage,
                ...$commercial, P::ProposalsSubmit,
                P::ReportsView, P::ReportsExport,
                // Marketing outcomes that reach the CRM (attribution reports), read-only.
                P::InsightsView, P::CampaignsView, P::AnalyticsView],
            // Runs procurement day to day, with the CRM records a tender needs. Verification and
            // approval of claims, documents and capability statements stay with Administrators.
            self::ProcurementManager => [...$readOnly, ...$enquiries,
                P::ProcurementView, P::ProcurementManage,
                P::OpportunitiesView, P::OpportunitiesManage, P::OpportunitiesDecide,
                P::DocumentsView, P::DocumentsManage, P::DocumentsPublish, P::DocumentsRestricted,
                P::RequestsView, P::RequestsDecide,
                P::CapabilitiesGenerate, P::CapabilitiesPublish,
                ...$crm,
                P::PartnershipsView,
                P::CommercialFinancialsView, P::ProposalsView, P::ProposalsManage, P::ProposalsSubmit,
                P::QuotationsView, P::ContractsView, P::CommercialDocumentsView, P::CommercialDocumentsManage,
                P::ReportsView,
            ],
            // Prepares campaigns, landing pages and emails and reads analytics. Approving campaigns and
            // emails, sending to subscribers, exporting subscribers and managing suppressions stay
            // with Administrators. No access to CRM, contracts or commercial documents (spec §49).
            self::MarketingManager => [...$readOnly, ...$editorial,
                P::CampaignsView, P::CampaignsManage, P::LandingPagesManage, P::EmailCampaignsManage,
                P::SubscribersView, P::AnalyticsView, P::SeoManage, P::RedirectsManage],
            self::Viewer => $readOnly,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $r) => $r->value, self::cases());
    }
}
