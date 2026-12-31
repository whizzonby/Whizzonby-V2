<?php

namespace App\Modules\BusinessDevelopment\Policies;

use App\Modules\BusinessDevelopment\Models\Activity;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use Illuminate\Database\Eloquent\Model;

/** Activities: confidential ones are visible only to their author and crm.activities.confidential holders. */
class ActivityPolicy extends MappedPolicy
{
    protected function viewPermission(): Permission
    {
        return Permission::CrmActivitiesView;
    }

    protected function managePermission(): Permission
    {
        return Permission::CrmActivitiesManage;
    }

    public function view(User $actor, Model $record): bool
    {
        return parent::view($actor, $record) && $record instanceof Activity && $record->isVisibleTo($actor);
    }

    public function update(User $actor, Model $record): bool
    {
        return parent::update($actor, $record) && $record instanceof Activity && $record->isVisibleTo($actor);
    }
}
