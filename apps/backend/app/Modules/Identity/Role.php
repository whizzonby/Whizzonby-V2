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
 * Procurement (Sprint 4) is never part of the read-only set: it holds confidential evidence.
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
            ],
            // Business Development knows which clients have agreed to disclosure, so it may read evidence.
            self::BusinessDevelopmentManager => [...$readOnly, ...$enquiries, P::PortfolioEvidence,
                // Opportunities feed business development; documents are read-only for this role.
                P::ProcurementView, P::OpportunitiesView, P::OpportunitiesManage, P::DocumentsView],
            // Runs procurement day to day. Verification and approval of claims, documents and
            // capability statements stay with Administrators (spec §35: approval distinct from editing).
            self::ProcurementManager => [...$readOnly, ...$enquiries,
                P::ProcurementView, P::ProcurementManage,
                P::OpportunitiesView, P::OpportunitiesManage, P::OpportunitiesDecide,
                P::DocumentsView, P::DocumentsManage, P::DocumentsPublish, P::DocumentsRestricted,
                P::RequestsView, P::RequestsDecide,
                P::CapabilitiesGenerate, P::CapabilitiesPublish,
            ],
            self::MarketingManager, self::Viewer => $readOnly,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $r) => $r->value, self::cases());
    }
}
