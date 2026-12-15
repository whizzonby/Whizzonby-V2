<?php

namespace App\Modules\Identity;

/**
 * The permissions that exist in the platform.
 *
 * Only features implemented in Sprint 1 are listed. Later modules (enquiries, CRM,
 * procurement, portfolio and so on) add their own permissions when they are built.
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
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $p) => $p->value, self::cases());
    }
}
