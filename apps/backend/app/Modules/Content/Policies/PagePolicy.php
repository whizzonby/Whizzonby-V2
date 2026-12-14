<?php

namespace App\Modules\Content\Policies;

use App\Modules\Content\Models\Page;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;

class PagePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canDo(Permission::PagesView);
    }

    public function view(User $actor, Page $page): bool
    {
        return $actor->canDo(Permission::PagesView);
    }

    public function create(User $actor): bool
    {
        return $actor->canDo(Permission::PagesCreate);
    }

    public function update(User $actor, Page $page): bool
    {
        return $actor->canDo(Permission::PagesUpdate);
    }

    public function publish(User $actor, ?Page $page = null): bool
    {
        return $actor->canDo(Permission::PagesPublish);
    }

    public function delete(User $actor, Page $page): bool
    {
        return $actor->canDo(Permission::PagesDelete);
    }

    public function restore(User $actor, Page $page): bool
    {
        return $actor->canDo(Permission::PagesDelete);
    }

    public function forceDelete(User $actor, Page $page): bool
    {
        return false;
    }
}
