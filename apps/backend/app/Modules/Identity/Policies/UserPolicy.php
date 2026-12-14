<?php

namespace App\Modules\Identity\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Identity\Role as SystemRole;
use Spatie\Permission\Models\Role;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canDo(Permission::UsersView);
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->canDo(Permission::UsersView);
    }

    public function create(User $actor): bool
    {
        return $actor->canDo(Permission::UsersCreate);
    }

    /** Only Super Administrators can edit Super Administrator accounts. */
    public function update(User $actor, User $target): bool
    {
        if ($target->isSuperAdministrator() && ! $actor->isSuperAdministrator()) {
            return false;
        }

        return $actor->canDo(Permission::UsersUpdate);
    }

    /** Nobody can deactivate their own account, so there is always a way back in. */
    public function deactivate(User $actor, User $target): bool
    {
        if ($actor->is($target)) {
            return false;
        }
        if ($target->isSuperAdministrator() && ! $actor->isSuperAdministrator()) {
            return false;
        }

        return $actor->canDo(Permission::UsersDeactivate);
    }

    /**
     * Nobody can change their own roles. Which roles an actor may hand out is limited by
     * assignableRoles(), so an Administrator can never create another Administrator or a Super Administrator.
     */
    public function assignRoles(User $actor, ?User $target = null): bool
    {
        if ($target !== null && $actor->is($target)) {
            return false;
        }
        if ($target !== null && $target->isSuperAdministrator() && ! $actor->isSuperAdministrator()) {
            return false;
        }

        return $actor->isSuperAdministrator() || ($actor->canDo(Permission::UsersUpdate) && $actor->canDo(Permission::UsersCreate));
    }

    /** @return list<string> role names the actor may assign */
    public static function assignableRoles(User $actor): array
    {
        if ($actor->isSuperAdministrator()) {
            return Role::query()->pluck('name')->all();
        }

        return Role::query()
            ->whereNotIn('name', [SystemRole::SuperAdministrator->value, SystemRole::Administrator->value])
            ->pluck('name')->all();
    }

    /** Accounts are deactivated, never deleted, so audit history keeps its actor references. */
    public function delete(User $actor, User $target): bool
    {
        return false;
    }

    public function forceDelete(User $actor, User $target): bool
    {
        return false;
    }
}
