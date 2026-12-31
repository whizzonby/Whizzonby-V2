<?php

namespace App\Modules\BusinessDevelopment\Policies;

use App\Modules\Identity\Permission;

/** Communication history: crm.communications.view / .manage. */
class CommunicationPolicy extends MappedPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::CrmCommunicationsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::CrmCommunicationsManage;
    }
}
