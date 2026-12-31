<?php

namespace App\Modules\Procurement\Policies;

use App\Modules\Identity\Permission;

/** Document requests and access grants contain personal data. They change only through DocumentRequestService; erasure follows the retention rules. */
class DocumentRequestPolicy extends PermissionPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::RequestsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::RequestsDecide;
    }
}
