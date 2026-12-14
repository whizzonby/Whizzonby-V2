<?php

namespace Database\Seeders;

use App\Modules\Identity\Permission;
use App\Modules\Identity\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Brings permissions and built-in roles in line with the code definitions. Safe to run in
 * every environment and safe to run repeatedly.
 *
 * - Super Administrator always ends up with exactly the permissions defined in code.
 * - Other built-in roles get their default permissions only when first created, so changes
 *   administrators make in the panel are kept.
 * - Permissions that no longer exist in code are removed.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permission::cases() as $permission) {
            PermissionModel::findOrCreate($permission->value, 'web');
        }
        PermissionModel::query()->where('guard_name', 'web')->whereNotIn('name', Permission::values())->delete();

        foreach (Role::cases() as $role) {
            $model = RoleModel::query()->where(['name' => $role->value, 'guard_name' => 'web'])->first();
            $isNew = $model === null;
            $model ??= RoleModel::create(['name' => $role->value, 'guard_name' => 'web']);

            if ($isNew || $role === Role::SuperAdministrator) {
                $model->syncPermissions(array_map(fn (Permission $p) => $p->value, $role->defaultPermissions()));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
