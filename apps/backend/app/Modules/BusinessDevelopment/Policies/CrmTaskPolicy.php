<?php

namespace App\Modules\BusinessDevelopment\Policies;

use App\Modules\BusinessDevelopment\Models\CrmTask;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use Illuminate\Database\Eloquent\Model;

/**
 * Tasks: everyone with CRM access sees and updates their own tasks; crm.tasks.view_all sees the
 * team's; crm.tasks.manage creates and reassigns.
 */
class CrmTaskPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canDo(Permission::CrmTasksManage) || $actor->canDo(Permission::CrmTasksViewAll) || $actor->canDo(Permission::CrmActivitiesView);
    }

    public function view(User $actor, Model $record): bool
    {
        return $record instanceof CrmTask && ($record->assigned_to === $actor->id || $actor->canDo(Permission::CrmTasksViewAll) || $actor->canDo(Permission::CrmTasksManage));
    }

    public function create(User $actor): bool
    {
        return $actor->canDo(Permission::CrmTasksManage);
    }

    public function update(User $actor, Model $record): bool
    {
        return $record instanceof CrmTask && ($record->assigned_to === $actor->id || $actor->canDo(Permission::CrmTasksManage));
    }

    public function delete(User $actor, Model $record): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
