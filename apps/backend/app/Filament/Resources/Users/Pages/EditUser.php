<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Policies\UserPolicy;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Spatie\Permission\PermissionRegistrar;

/**
 * @property User $record
 */
class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /** @var list<string> */
    private array $rolesBefore = [];

    protected function beforeSave(): void
    {
        $this->rolesBefore = $this->record->roles()->pluck('name')->sort()->values()->all();
    }

    protected function afterSave(): void
    {
        $after = $this->record->roles()->pluck('name')->sort()->values()->all();

        if ($after !== $this->rolesBefore) {
            $allowed = UserPolicy::assignableRoles(auth()->user());
            // Roles the actor can't grant must not have been added.
            if (array_diff(array_diff($after, $this->rolesBefore), $allowed) !== []) {
                throw new AuthorizationException('You are not permitted to assign one or more of these roles.');
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
            app(AuditLogger::class)->record('access.user_roles_changed', $this->record, old: ['roles' => $this->rolesBefore], new: ['roles' => $after]);
        }
    }
}
