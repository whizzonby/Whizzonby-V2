<?php

use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Filament\Resources\ContentPages\ContentPageResource;
use App\Filament\Resources\NavigationItems\NavigationItemResource;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Users\UserResource;
use App\Modules\Audit\AuditLogger;
use App\Modules\Content\Models\Page;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Identity\Policies\UserPolicy;
use App\Modules\Identity\Role;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Spatie\Permission\Models\Role as RoleModel;

beforeEach(fn () => Filament::setCurrentPanel('admin'));

dataset('protected admin routes', [
    'administrators' => ['/admin/administrators', Permission::UsersView],
    'roles' => ['/admin/roles', Permission::RolesView],
    'audit logs' => ['/admin/audit-logs', Permission::AuditLogsView],
    'pages' => ['/admin/pages', Permission::PagesView],
    'navigation' => ['/admin/navigation', Permission::NavigationView],
    'company settings' => ['/admin/settings/company', Permission::SettingsView],
    'branding settings' => ['/admin/settings/branding', Permission::SettingsView],
    // Sprint 3
    'projects' => ['/admin/projects', Permission::PortfolioView],
    'create project' => ['/admin/projects/create', Permission::PortfolioCreate],
    'case studies' => ['/admin/case-studies', Permission::PortfolioView],
    'products' => ['/admin/products', Permission::PortfolioView],
    'technologies' => ['/admin/technologies', Permission::PortfolioView],
    'industries' => ['/admin/industries', Permission::IndustriesView],
    'create industry' => ['/admin/industries/create', Permission::IndustriesManage],
    // Sprint 4: procurement
    'procurement overview' => ['/admin/procurement', Permission::ProcurementView],
    'opportunities' => ['/admin/procurement/opportunities', Permission::OpportunitiesView],
    'create opportunity' => ['/admin/procurement/opportunities/create', Permission::OpportunitiesManage],
    'procurement enquiries' => ['/admin/procurement/enquiries', Permission::EnquiriesView],
    'document requests' => ['/admin/procurement/document-requests', Permission::RequestsView],
    'document library' => ['/admin/procurement/documents', Permission::DocumentsView],
    'create document' => ['/admin/procurement/documents/create', Permission::DocumentsManage],
    'capability statements' => ['/admin/procurement/capability-statements', Permission::ProcurementView],
    'create capability statement' => ['/admin/procurement/capability-statements/create', Permission::CapabilitiesGenerate],
    'supplier registrations' => ['/admin/procurement/supplier-registrations', Permission::ProcurementView],
    'credentials' => ['/admin/procurement/credentials', Permission::ProcurementView],
    'insurance' => ['/admin/procurement/insurance', Permission::ProcurementView],
    'create insurance' => ['/admin/procurement/insurance/create', Permission::ProcurementManage],
    'readiness checklist' => ['/admin/procurement/readiness', Permission::ProcurementView],
    'compliance statements' => ['/admin/procurement/compliance', Permission::ProcurementView],
    'deadlines' => ['/admin/procurement/deadlines', Permission::ProcurementView],
]);

it('enforces permissions on every protected admin route', function (string $url, Permission $permission) {
    foreach (Role::cases() as $role) {
        $user = adminWithMfa($role);
        $expected = in_array($permission, $role->defaultPermissions(), true) ? 200 : 403;
        $this->actingAs($user)->get($url)->assertStatus($expected);
    }
})->with('protected admin routes');

it('gives the Super Administrator every permission explicitly', function () {
    $role = RoleModel::findByName(Role::SuperAdministrator->value, 'web');
    expect($role->permissions->pluck('name')->sort()->values()->all())->toBe(collect(Permission::values())->sort()->values()->all());
});

it('only registers permissions for implemented features', function () {
    expect(Spatie\Permission\Models\Permission::pluck('name')->sort()->values()->all())
        ->toBe(collect(Permission::values())->sort()->values()->all());
});

it('never allows audit logs to be edited or deleted, even by a Super Administrator', function () {
    $this->actingAs($user = adminWithMfa());
    $log = app(AuditLogger::class)->record('test.event');

    expect($user->can('update', $log))->toBeFalse()
        ->and($user->can('delete', $log))->toBeFalse()
        ->and(fn () => $log->update(['event' => 'tampered']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});

it('prevents administrators from deactivating themselves or deleting accounts', function () {
    $actor = adminWithMfa(Role::Administrator);
    $other = admin(Role::Viewer);

    expect($actor->can('deactivate', $actor))->toBeFalse()
        ->and($actor->can('deactivate', $other))->toBeTrue()
        ->and($actor->can('delete', $other))->toBeFalse();
});

it('prevents Administrators from editing Super Administrators or granting privileged roles', function () {
    $actor = adminWithMfa(Role::Administrator);
    $super = admin(Role::SuperAdministrator);

    expect($actor->can('update', $super))->toBeFalse()
        ->and($actor->can('deactivate', $super))->toBeFalse()
        ->and(UserPolicy::assignableRoles($actor))
        ->not->toContain(Role::SuperAdministrator->value)
        ->not->toContain(Role::Administrator->value);
});

it('prevents anyone changing their own roles', function () {
    $super = adminWithMfa();
    expect($super->can('assignRoles', [User::class, $super]))->toBeFalse();
});

it('locks the Super Administrator role and built-in roles', function () {
    $super = adminWithMfa();
    $superRole = RoleModel::findByName(Role::SuperAdministrator->value, 'web');
    $viewerRole = RoleModel::findByName(Role::Viewer->value, 'web');

    expect($super->can('update', $superRole))->toBeFalse()
        ->and($super->can('delete', $viewerRole))->toBeFalse()
        ->and($super->can('update', $viewerRole))->toBeTrue();
});

it('blocks publishing pages without the publish permission at model level', function () {
    // Marketing Manager can view pages but not publish them.
    $this->actingAs(adminWithMfa(Role::MarketingManager));
    $page = Page::factory()->create();

    expect(fn () => $page->update(['status' => Page::STATUS_PUBLISHED]))->toThrow(AuthorizationException::class);
});

it('hides navigation for features a role cannot use', function () {
    $this->actingAs(adminWithMfa(Role::Viewer));

    expect(UserResource::canViewAny())->toBeFalse()
        ->and(RoleResource::canViewAny())->toBeFalse()
        ->and(AuditLogResource::canViewAny())->toBeFalse()
        ->and(ContentPageResource::canViewAny())->toBeTrue()
        ->and(ContentPageResource::canCreate())->toBeFalse()
        ->and(NavigationItemResource::canCreate())->toBeFalse();
});
