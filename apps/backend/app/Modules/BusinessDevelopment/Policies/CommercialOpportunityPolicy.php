<?php

namespace App\Modules\BusinessDevelopment\Policies;

use App\Modules\Identity\Permission;

/** Sales opportunities: crm.opportunities.view / .manage. */
class CommercialOpportunityPolicy extends MappedPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::CrmOpportunitiesView;
    }

    protected function managePermission(): Permission
    {
        return Permission::CrmOpportunitiesManage;
    }
}
