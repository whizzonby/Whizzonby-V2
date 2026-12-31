<?php

namespace App\Modules\BusinessDevelopment\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use Illuminate\Database\Eloquent\Model;

/**
 * Base policy for CRM records: one permission to see, one to change. Records with history
 * are archived or closed through their workflow, never deleted from the admin panel. Workflow
 * steps (approve, execute, convert, merge…) are authorised again by the services.
 */
abstract class MappedPolicy
{
    abstract protected function viewPermission(): Permission;

    abstract protected function managePermission(): Permission;

    public function viewAny(User $actor): bool
    {
        return $actor->canDo($this->viewPermission());
    }

    public function view(User $actor, Model $record): bool
    {
        return $actor->canDo($this->viewPermission());
    }

    public function create(User $actor): bool
    {
        return $actor->canDo($this->managePermission());
    }

    public function update(User $actor, Model $record): bool
    {
        return $actor->canDo($this->managePermission());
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
