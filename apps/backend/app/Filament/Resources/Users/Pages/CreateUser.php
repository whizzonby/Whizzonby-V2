<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Policies\UserPolicy;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Spatie\Permission\PermissionRegistrar;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /**
     * Re-checks on the server that every assigned role is one this actor is allowed to grant.
     * The panel runs in a database transaction, so throwing here rolls back the new account.
     */
    protected function afterCreate(): void
    {
        $user = $this->getRecord();
        $actor = auth()->user();
        if (! $user instanceof User || ! $actor instanceof User) {
            throw new AuthorizationException;
        }

        $assigned = $user->roles()->pluck('name')->sort()->values()->all();
        if (array_diff($assigned, UserPolicy::assignableRoles($actor)) !== []) {
            throw new AuthorizationException('You are not permitted to assign one or more of these roles.');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(AuditLogger::class)->record('access.user_roles_changed', $user, new: ['roles' => $assigned]);
    }
}
