<?php

namespace App\Modules\Procurement\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use Illuminate\Database\Eloquent\Model;

/**
 * Base policy for procurement records: one permission to see, one to change. Deletion is
 * deliberately narrower (see each subclass): records with history are archived, not deleted.
 * Workflow transitions are authorised separately by the workflow services.
 */
abstract class PermissionPolicy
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
