<?php

namespace App\Modules\Portfolio\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Portfolio\Models\Technology;

class TechnologyPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canDo(Permission::PortfolioView);
    }

    public function view(User $actor, Technology $technology): bool
    {
        return $actor->canDo(Permission::PortfolioView);
    }

    public function create(User $actor): bool
    {
        return $actor->canDo(Permission::PortfolioUpdate);
    }

    public function update(User $actor, Technology $technology): bool
    {
        return $actor->canDo(Permission::PortfolioUpdate);
    }

    /** A technology used by a project can't be deleted (restrictive foreign key). */
    public function delete(User $actor, Technology $technology): bool
    {
        return $actor->canDo(Permission::PortfolioUpdate) && ! $technology->projects()->exists();
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
