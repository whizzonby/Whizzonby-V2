<?php

namespace App\Modules\Commercial\Policies;

use App\Modules\Identity\Permission;

/** Tax rates: visible to quotation users, configured only with commercial.tax_rates.approve. */
class TaxRatePolicy extends MappedPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::QuotationsView;
    }

    protected function managePermission(): Permission
    {
        return Permission::TaxRatesApprove;
    }
}
