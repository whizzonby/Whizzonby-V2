<?php

namespace App\Modules\Procurement\Policies;

use App\Modules\Identity\Permission;

/** Procurement documents and their versions. Workflow steps are authorised by DocumentWorkflow. */
class DocumentPolicy extends PermissionPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::DocumentsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::DocumentsManage;
    }
}
