<?php

namespace App\Modules\Identity\Models;

use App\Modules\Audit\AuditLogger;
use App\Modules\Audit\Concerns\Auditable;
use App\Modules\Identity\Permission;
use App\Modules\Identity\Role;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Spatie\Permission\Traits\HasRoles;

/**
 * An administrative user. There is no public registration: accounts are created with
 * `php artisan whizzonby:create-admin` or by an administrator in the panel.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property bool $is_active
 * @property ?Carbon $deactivated_at
 * @property ?Carbon $last_login_at
 * @property ?string $last_login_ip
 */
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, HasRoles, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, Notifiable;

    protected string $guard_name = 'web';

    protected $fillable = ['name', 'email', 'password', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    /**
     * Defaults so a freshly created model exposes the MFA columns. Strict mode otherwise throws
     * when Filament checks MFA state on an instance that was never reloaded from the database.
     */
    protected $attributes = [
        'is_active' => true,
        'app_authentication_secret' => null,
        'app_authentication_recovery_codes' => null,
    ];

    /** Audit metadata is recorded for these fields, but their values never are. */
    public function auditRedacted(): array
    {
        return ['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'];
    }

    public function auditIgnored(): array
    {
        return ['last_login_at', 'last_login_ip', 'remember_token'];
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    /** MFA enrolment changes are security events in their own right, not just generic updates. */
    protected static function booted(): void
    {
        static::updated(function (User $user): void {
            if (! $user->wasChanged('app_authentication_secret')) {
                return;
            }
            $enabled = filled($user->app_authentication_secret);
            app(AuditLogger::class)->record(
                $enabled ? 'auth.mfa_enabled' : 'auth.mfa_disabled',
                $user,
                $enabled ? 'Authenticator app MFA enabled' : 'Authenticator app MFA disabled',
            );
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $this->roles()->exists();
    }

    public function isSuperAdministrator(): bool
    {
        return $this->hasRole(Role::SuperAdministrator->value);
    }

    public function hasMultiFactorEnabled(): bool
    {
        return filled($this->app_authentication_secret);
    }

    public function canDo(Permission $permission): bool
    {
        return $this->can($permission->value);
    }

    /** @param Builder<User> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
