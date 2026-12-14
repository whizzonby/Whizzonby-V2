<?php

namespace App\Modules\Content\Policies;

use App\Modules\Content\Models\NavigationItem;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;

class NavigationItemPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canDo(Permission::NavigationView);
    }

    public function view(User $actor, NavigationItem $item): bool
    {
        return $actor->canDo(Permission::NavigationView);
    }

    public function create(User $actor): bool
    {
        return $actor->canDo(Permission::NavigationManage);
    }

    public function update(User $actor, NavigationItem $item): bool
    {
        return $actor->canDo(Permission::NavigationManage);
    }

    public function delete(User $actor, NavigationItem $item): bool
    {
        return $actor->canDo(Permission::NavigationManage);
    }

    public function reorder(User $actor): bool
    {
        return $actor->canDo(Permission::NavigationManage);
    }
}
