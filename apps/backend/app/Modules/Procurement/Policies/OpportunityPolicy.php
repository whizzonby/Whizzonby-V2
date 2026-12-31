<?php

namespace App\Modules\Procurement\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Models\Opportunity;
use Illuminate\Database\Eloquent\Model;

/** Internal tender opportunities, their checklists, requirements and deadlines. Status changes are authorised by OpportunityWorkflow. */
class OpportunityPolicy extends PermissionPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::OpportunitiesView;
    }

    protected function managePermission(): Permission
    {
        return Permission::OpportunitiesManage;
    }

    public function delete(User $actor, Model $record): bool
    {
        // Checklist lines, requirements and custom deadlines can be removed; opportunities are archived instead.
        return $actor->canDo(Permission::OpportunitiesManage) && ! $record instanceof Opportunity;
    }
}
