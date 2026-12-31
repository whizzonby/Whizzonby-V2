<?php

namespace App\Modules\Commercial\Policies;

use App\Modules\Identity\Permission;

/** Proposals: commercial.proposals.view / .manage. */
class ProposalPolicy extends MappedPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::ProposalsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::ProposalsManage;
    }
}
