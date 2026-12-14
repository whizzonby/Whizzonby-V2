<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\RoleResource;
use App\Modules\Audit\AuditLogger;
use Filament\Resources\Pages\CreateRecord;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class CreateRole extends CreateRecord
{
    protected static string $resource = RoleResource::class;

    /** Filament syncs the pivot directly, so the permission cache is cleared and the change is audited here. */
    protected function afterCreate(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $role = $this->getRecord();
        if (! $role instanceof Role) {
            return;
        }

        app(AuditLogger::class)->record(
            'access.role_permissions_updated',
            $role,
            "Permissions updated for role {$role->name}",
            new: ['permissions' => $role->permissions()->pluck('name')->sort()->values()->all()],
        );
    }
}
