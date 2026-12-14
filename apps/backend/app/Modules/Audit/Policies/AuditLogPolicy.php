<?php

namespace App\Modules\Audit\Policies;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;

/** Audit logs are read-only for everyone, Super Administrators included. */
class AuditLogPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canDo(Permission::AuditLogsView);
    }

    public function view(User $actor, AuditLog $log): bool
    {
        return $actor->canDo(Permission::AuditLogsView);
    }

    public function create(User $actor): bool
    {
        return false;
    }

    public function update(User $actor, AuditLog $log): bool
    {
        return false;
    }

    public function delete(User $actor, AuditLog $log): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
