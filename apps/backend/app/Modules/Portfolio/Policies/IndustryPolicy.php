<?php

namespace App\Modules\Portfolio\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Portfolio\Models\Industry;

class IndustryPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canDo(Permission::IndustriesView);
    }

    public function view(User $actor, Industry $industry): bool
    {
        return $actor->canDo(Permission::IndustriesView);
    }

    public function create(User $actor): bool
    {
        return $actor->canDo(Permission::IndustriesManage);
    }

    public function update(User $actor, Industry $industry): bool
    {
        return $actor->canDo(Permission::IndustriesManage);
    }

    /** The seven approved sectors are permanent (routes and navigation depend on them). Unpublish instead. */
    public function delete(User $actor, Industry $industry): bool
    {
        return $actor->canDo(Permission::IndustriesManage) && ! in_array($industry->slug, Industry::APPROVED_SLUGS, true);
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
