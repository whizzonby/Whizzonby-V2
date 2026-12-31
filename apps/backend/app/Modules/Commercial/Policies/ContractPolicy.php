<?php

namespace App\Modules\Commercial\Policies;

use App\Modules\Identity\Permission;

/** Contracts: commercial.contracts.view / .manage (execution needs .execute in the workflow). */
class ContractPolicy extends MappedPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::ContractsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::ContractsManage;
    }
}
