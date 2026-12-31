<?php

namespace App\Modules\BusinessDevelopment\Policies;

use App\Modules\Identity\Permission;

/** Leads: crm.leads.view / .manage. */
class LeadPolicy extends MappedPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::CrmLeadsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::CrmLeadsManage;
    }
}
