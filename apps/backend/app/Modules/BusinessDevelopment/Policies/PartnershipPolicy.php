<?php

namespace App\Modules\BusinessDevelopment\Policies;

use App\Modules\Identity\Permission;

/** Partnerships: partnerships.view / .manage (activation needs partnerships.approve in the workflow). */
class PartnershipPolicy extends MappedPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::PartnershipsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::PartnershipsManage;
    }
}
