<?php

namespace App\Modules\Portfolio\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Portfolio\Models\ProjectEvidence;

/** Private evidence: only holders of portfolio.evidence can see or manage it. */
class ProjectEvidencePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canDo(Permission::PortfolioEvidence);
    }

    public function view(User $actor, ProjectEvidence $evidence): bool
    {
        return $actor->canDo(Permission::PortfolioEvidence);
    }

    public function create(User $actor): bool
    {
        return $actor->canDo(Permission::PortfolioEvidence);
    }

    public function update(User $actor, ProjectEvidence $evidence): bool
    {
        return $actor->canDo(Permission::PortfolioEvidence);
    }

    public function delete(User $actor, ProjectEvidence $evidence): bool
    {
        return $actor->canDo(Permission::PortfolioEvidence);
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
