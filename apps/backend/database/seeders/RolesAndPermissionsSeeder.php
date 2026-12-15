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
 * - Other built-in roles get their default permissions when first created. Afterwards they
 *   only receive *newly introduced* permissions that their defaults include, so changes
 *   administrators make in the panel are kept.
 * - Permissions that no longer exist in code are removed.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Permissions that did not exist before this run (e.g. added by a new sprint).
        $existing = PermissionModel::query()->where('guard_name', 'web')->pluck('name')->all();
        $introduced = [];
        foreach (Permission::cases() as $permission) {
            PermissionModel::findOrCreate($permission->value, 'web');
            if (! in_array($permission->value, $existing, true)) {
                $introduced[] = $permission->value;
            }
        }
        PermissionModel::query()->where('guard_name', 'web')->whereNotIn('name', Permission::values())->delete();

        foreach (Role::cases() as $role) {
            $model = RoleModel::query()->where(['name' => $role->value, 'guard_name' => 'web'])->first();
            $isNew = $model === null;
            $model ??= RoleModel::create(['name' => $role->value, 'guard_name' => 'web']);

            $defaults = array_map(fn (Permission $p) => $p->value, $role->defaultPermissions());
            if ($isNew || $role === Role::SuperAdministrator) {
                $model->syncPermissions($defaults);
            } else {
                // Existing roles keep any changes made in the panel, but receive newly
                // introduced permissions that their defaults include.
                $grant = array_values(array_intersect($introduced, $defaults));
                if ($grant !== []) {
                    $model->givePermissionTo($grant);
                }
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
