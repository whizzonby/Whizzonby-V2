<?php

namespace App\Modules\BusinessDevelopment\Policies;

use App\Modules\Identity\Permission;

/** Email templates: visible to communication users, edited with crm.templates.manage. */
class CommunicationTemplatePolicy extends MappedPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::CrmCommunicationsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::CrmTemplatesManage;
    }
}
