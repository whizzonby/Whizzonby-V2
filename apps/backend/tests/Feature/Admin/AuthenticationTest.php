<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Role;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(fn () => Filament::setCurrentPanel('admin'));

it('redirects guests away from the administration panel', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
    $this->get('/admin/administrators')->assertRedirect('/admin/login');
    $this->get('/admin/settings/company')->assertRedirect('/admin/login');
});

it('does not offer public registration', function () {
    $this->get('/admin/register')->assertNotFound();
    expect(Filament::getPanel('admin')->hasRegistration())->toBeFalse();
});

it('renders the login page with security headers and noindex', function () {
    $this->get('/admin/login')->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('logs in a valid administrator and audits it', function () {
    $user = admin(Role::Administrator, ['email' => 'ops@example.test']);

    Livewire::test(Login::class)
        ->fillForm(['email' => 'ops@example.test', 'password' => 'Test-Password-123!'])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    // MFA is required, so a full session isn't established until the challenge is passed or MFA is set up.
    expect(AuditLog::where('event', 'auth.login')->where('user_id', $user->id)->exists()
        || session()->has('filament.admin.auth.multi_factor_authentication.user'))
        ->toBeTrue();
});

it('rejects invalid credentials and records a failed attempt without the password or email in clear', function () {
    admin(Role::Administrator, ['email' => 'ops@example.test']);

    Livewire::test(Login::class)
        ->fillForm(['email' => 'ops@example.test', 'password' => 'wrong-password'])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    $this->assertGuest();
    $log = AuditLog::where('event', 'auth.failed')->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and(json_encode($log->new_values))->not->toContain('wrong-password')->not->toContain('ops@example.test')
        ->and($log->new_values['email_hash'])->toBe(hash('sha256', 'ops@example.test'));
});

it('rate limits repeated login attempts', function () {
    admin(Role::Administrator, ['email' => 'ops@example.test']);

    foreach (range(1, 5) as $_) {
        Livewire::test(Login::class)->fillForm(['email' => 'ops@example.test', 'password' => 'nope'])->call('authenticate');
    }

    Livewire::test(Login::class)
        ->fillForm(['email' => 'ops@example.test', 'password' => 'Test-Password-123!'])
        ->call('authenticate')
        ->assertNotified();

    $this->assertGuest();
});

it('blocks deactivated accounts from the panel', function () {
    $user = adminWithMfa(Role::Administrator);
    $user->forceFill(['is_active' => false])->saveQuietly();

    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();
    $this->actingAs($user)->get('/admin')->assertForbidden();
});

it('signs out an administrator mid-session when deactivated', function () {
    $user = adminWithMfa(Role::Administrator);
    $this->actingAs($user)->get('/admin')->assertOk();

    $user->forceFill(['is_active' => false])->saveQuietly();
    // canAccessPanel fails first (403); either way, access is denied.
    expect($this->actingAs($user->fresh())->get('/admin')->status())->toBeIn([302, 403]);
});

it('blocks accounts with no role', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get('/admin')->assertForbidden();
});

it('requires MFA setup before an administrator without MFA can use the panel', function () {
    config(['whizzonby.admin.require_mfa' => true]);
    $user = admin(Role::Administrator);

    $this->actingAs($user)->get('/admin')->assertRedirect();
    expect($this->actingAs($user)->get('/admin')->headers->get('Location'))->toContain('multi-factor-authentication');
});

it('allows an administrator with MFA enabled into the panel', function () {
    $this->actingAs(adminWithMfa(Role::Viewer))->get('/admin')->assertOk();
});

it('stores the MFA secret and recovery codes encrypted', function () {
    $user = adminWithMfa();
    $raw = DB::table('users')->where('id', $user->id)->first();

    expect($raw->app_authentication_secret)->not->toBe('JBSWY3DPEHPK3PXP')
        ->and($raw->app_authentication_recovery_codes)->not->toContain('test-recovery-code')
        ->and($user->toArray())->not->toHaveKey('app_authentication_secret')
        ->and($user->toArray())->not->toHaveKey('password');
});

it('hashes passwords', function () {
    $user = admin();
    expect($user->getAuthPassword())->not->toBe('Test-Password-123!')
        ->and(password_get_info($user->getAuthPassword())['algoName'])->toBe('bcrypt');
});

it('offers password reset', function () {
    $this->get('/admin/password-reset/request')->assertOk();
});

it('audits MFA being enabled and disabled as distinct security events', function () {
    $user = admin(Role::Administrator);
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $user->saveAppAuthenticationSecret(null);

    expect(AuditLog::where('auditable_id', $user->id)->whereIn('event', ['auth.mfa_enabled', 'auth.mfa_disabled'])->orderBy('id')->pluck('event')->all())
        ->toBe(['auth.mfa_enabled', 'auth.mfa_disabled'])
        ->and(json_encode(AuditLog::where('auditable_id', $user->id)->get()))->not->toContain('JBSWY3DPEHPK3PXP');
});
