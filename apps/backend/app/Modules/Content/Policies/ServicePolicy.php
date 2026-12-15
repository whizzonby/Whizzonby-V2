<?php

namespace App\Modules\Content\Policies;

use App\Modules\Content\Models\Service;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;

class ServicePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canDo(Permission::ServicesView);
    }

    public function view(User $actor, Service $service): bool
    {
        return $actor->canDo(Permission::ServicesView);
    }

    public function create(User $actor): bool
    {
        return $actor->canDo(Permission::ServicesManage);
    }

    public function update(User $actor, Service $service): bool
    {
        return $actor->canDo(Permission::ServicesManage);
    }

    /** The seven approved services are permanent (routes and navigation depend on them). Unpublish instead. */
    public function delete(User $actor, Service $service): bool
    {
        return $actor->canDo(Permission::ServicesManage) && ! in_array($service->slug, Service::APPROVED_SLUGS, true);
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
