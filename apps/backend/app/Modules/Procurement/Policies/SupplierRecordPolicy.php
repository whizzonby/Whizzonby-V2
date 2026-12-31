<?php

namespace App\Modules\Procurement\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Model;

/** Registrations, credentials, insurance, readiness requirements and compliance topics. */
class SupplierRecordPolicy extends PermissionPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::ProcurementView;
    }

    protected function managePermission(): Permission
    {
        return Permission::ProcurementManage;
    }

    public function delete(User $actor, Model $record): bool
    {
        // Managers may remove a record that was never verified; verified records are kept as evidence.
        $status = $record->getAttribute('verification_status');

        return $actor->canDo(Permission::ProcurementManage) && ! ($status instanceof VerificationStatus && $status === VerificationStatus::Verified);
    }
}
