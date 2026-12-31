<?php

namespace App\Modules\Procurement\Policies;

use App\Modules\Identity\Permission;

/** Capability statements and templates. Approval and publication are authorised by CapabilityStatements. */
class CapabilityStatementPolicy extends PermissionPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::ProcurementView;
    }

    protected function managePermission(): Permission
    {
        return Permission::CapabilitiesGenerate;
    }
}
