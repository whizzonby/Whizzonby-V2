<?php

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Feature tests run against PostgreSQL (database `whizzonby_test`) in a transaction per test.
| Structural seed data (roles, permissions, menus) is loaded for every feature test.
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        $this->seed(DatabaseSeeder::class);
    })
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');

/** Creates an active administrator with the given built-in role. */
function admin(Role $role = Role::SuperAdministrator, array $attributes = []): User
{
    return User::factory()->withRole($role->value)->create($attributes);
}

/** A user with MFA already set up, so panel tests aren't redirected to MFA setup. */
function adminWithMfa(Role $role = Role::SuperAdministrator): User
{
    $user = admin($role);
    $user->forceFill([
        'app_authentication_secret' => 'JBSWY3DPEHPK3PXP',
        'app_authentication_recovery_codes' => ['test-recovery-code'],
    ])->saveQuietly();

    return $user->refresh();
}
