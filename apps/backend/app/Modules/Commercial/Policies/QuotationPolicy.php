<?php

namespace App\Modules\Commercial\Policies;

use App\Modules\Identity\Permission;

/** Quotations: commercial.quotations.view / .manage. */
class QuotationPolicy extends MappedPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::QuotationsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::QuotationsManage;
    }
}
