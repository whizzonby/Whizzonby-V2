<?php

namespace App\Modules\Audit\Listeners;

use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Str;
use Spatie\Permission\Events\PermissionAttachedEvent;
use Spatie\Permission\Events\PermissionDetachedEvent;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Records authentication and access-control events in the audit log.
 * The credentials themselves are never recorded.
 */
class RecordSecurityEvents
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function login(Login $event): void
    {
        $user = $event->user;
        if ($user instanceof User) {
            // Save quietly so routine logins don't create an extra "user.updated" record.
            $user->forceFill(['last_login_at' => now(), 'last_login_ip' => request()->ip()])->saveQuietly();
        }
        $this->audit->record('auth.login', $user instanceof User ? $user : null, userId: $user->getAuthIdentifier());
    }

    public function failed(Failed $event): void
    {
        // Store only a hash of the email so failed attempts can be correlated without recording what was typed.
        $email = (string) ($event->credentials['email'] ?? '');
        $this->audit->record(
            'auth.failed',
            description: 'Failed administrator login attempt',
            new: ['email_hash' => $email === '' ? null : hash('sha256', Str::lower($email))],
            userId: $event->user?->getAuthIdentifier(),
        );
    }

    public function logout(Logout $event): void
    {
        $this->audit->record('auth.logout', userId: $event->user->getAuthIdentifier());
    }

    public function lockout(Lockout $event): void
    {
        $this->audit->record('auth.lockout', description: 'Login rate limit reached');
    }

    public function passwordReset(PasswordReset $event): void
    {
        $this->audit->record('auth.password_reset', $event->user instanceof User ? $event->user : null, userId: $event->user->getAuthIdentifier());
    }

    public function roleAttached(RoleAttachedEvent $event): void
    {
        $this->audit->record('access.role_assigned', $event->model, new: ['roles' => $this->names($event->rolesOrIds, Role::class)]);
    }

    public function roleDetached(RoleDetachedEvent $event): void
    {
        $this->audit->record('access.role_removed', $event->model, old: ['roles' => $this->names($event->rolesOrIds, Role::class)]);
    }

    public function permissionAttached(PermissionAttachedEvent $event): void
    {
        $this->audit->record('access.permission_granted', $event->model, new: ['permissions' => $this->names($event->permissionsOrIds, Permission::class)]);
    }

    public function permissionDetached(PermissionDetachedEvent $event): void
    {
        $this->audit->record('access.permission_revoked', $event->model, old: ['permissions' => $this->names($event->permissionsOrIds, Permission::class)]);
    }

    /**
     * @param  class-string<Model>  $model
     * @return list<string>
     */
    private function names(mixed $items, string $model): array
    {
        $items = collect(is_iterable($items) ? $items : [$items]);
        $ids = $items->map(fn ($i) => is_object($i) ? $i->getKey() : $i)->all();

        return $model::query()->whereKey($ids)->pluck('name')->values()->all();
    }

    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'login',
            Failed::class => 'failed',
            Logout::class => 'logout',
            Lockout::class => 'lockout',
            PasswordReset::class => 'passwordReset',
            RoleAttachedEvent::class => 'roleAttached',
            RoleDetachedEvent::class => 'roleDetached',
            PermissionAttachedEvent::class => 'permissionAttached',
            PermissionDetachedEvent::class => 'permissionDetached',
        ];
    }
}
