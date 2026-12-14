<?php

namespace App\Modules\Identity\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Identity\Role as SystemRole;
use Spatie\Permission\Models\Role;

class RolePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canDo(Permission::RolesView);
    }

    public function view(User $actor, Role $role): bool
    {
        return $actor->canDo(Permission::RolesView);
    }

    public function create(User $actor): bool
    {
        return $actor->canDo(Permission::RolesManage);
    }

    /** The Super Administrator role is fixed: its permissions always come from code. */
    public function update(User $actor, Role $role): bool
    {
        return $actor->canDo(Permission::RolesManage) && $role->name !== SystemRole::SuperAdministrator->value;
    }

    /** Built-in roles can't be deleted. Custom roles can, but only when no account holds them. */
    public function delete(User $actor, Role $role): bool
    {
        return $actor->canDo(Permission::RolesManage)
            && ! in_array($role->name, SystemRole::values(), true)
            && $role->users()->count() === 0;
    }
}
