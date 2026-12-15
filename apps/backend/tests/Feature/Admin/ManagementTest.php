<?php

use App\Filament\Pages\Settings\CompanyInformation;
use App\Filament\Pages\Settings\ContactDetails;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Resources\ContentPages\Pages\CreateContentPage;
use App\Filament\Resources\NavigationItems\Pages\CreateNavigationItem;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Modules\Audit\AuditLogger;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Content\Models\NavigationItem;
use App\Modules\Content\Models\NavigationMenu;
use App\Modules\Content\Models\Page;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Role;
use App\Modules\Settings\Models\SiteSetting;
use App\Modules\Settings\SettingsRegistry;
use Database\Seeders\DevelopmentSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

beforeEach(fn () => Filament::setCurrentPanel('admin'));

describe('company settings', function () {
    it('lets an Administrator update and verify company settings', function () {
        $this->actingAs(adminWithMfa(Role::Administrator));

        // Step 1: enter the value (cannot be verified in the same save).
        Livewire::test(ContactDetails::class)
            ->set('data.contact.general_email.value', 'hello@example.test')
            ->set('data.contact.general_email.is_public', true)
            ->call('save')
            ->assertNotified();

        // Step 2: after review, verify it.
        Livewire::test(ContactDetails::class)
            ->set('data.contact.general_email.is_verified', true)
            ->call('save');

        $s = SiteSetting::where(['group' => 'contact', 'key' => 'general_email'])->firstOrFail();
        expect($s->value)->toBe('hello@example.test')->and($s->isPublished())->toBeTrue()
            ->and($s->verified_by)->not->toBeNull();
        expect($this->getJson('/api/v1/site/settings')->json('data.contact.general_email'))->toBe('hello@example.test');
    });

    it('does not let a Viewer save settings', function () {
        $this->actingAs(adminWithMfa(Role::Viewer));

        Livewire::test(CompanyInformation::class)
            ->set('data.company.description.value', 'Tampered')
            ->call('save')
            ->assertForbidden();

        expect(SiteSetting::where('key', 'description')->exists())->toBeFalse();
    });

    it('does not let a user without settings.verify publish a fact', function () {
        // Content Manager can view settings but not update or verify them.
        $this->actingAs($user = adminWithMfa(Role::ContentManager));
        $user->givePermissionTo('settings.update');

        Livewire::test(ContactDetails::class)
            ->set('data.contact.phone.value', '+44 0000')
            ->set('data.contact.phone.is_verified', true)
            ->set('data.contact.phone.is_public', true)
            ->call('save');

        $s = SiteSetting::where(['group' => 'contact', 'key' => 'phone'])->firstOrFail();
        expect($s->value)->toBe('+44 0000')->and($s->is_verified)->toBeFalse()->and($s->is_public)->toBeFalse();
    });

    it('audits settings changes', function () {
        $this->actingAs($user = adminWithMfa(Role::Administrator));
        Livewire::test(CompanyInformation::class)->set('data.company.description.value', 'A description')->call('save');

        expect(AuditLog::where('event', 'site_setting.created')->where('user_id', $user->id)->exists())->toBeTrue();
    });
});

describe('settings re-verification workflow (Sprint 2 §3.5)', function () {
    function verifiedEmail(string $value = 'hello@example.test'): SiteSetting
    {
        return SiteSetting::create(['group' => 'contact', 'key' => 'general_email', 'value' => $value, 'is_public' => true, 'is_verified' => true]);
    }

    it('removes verification, records the reset and warns when a verified value is changed', function () {
        $this->actingAs(adminWithMfa(Role::Administrator));
        verifiedEmail();

        Livewire::test(ContactDetails::class)
            ->assertSet('statuses', fn ($st) => $st['contact.general_email'] === 'published')
            ->set('data.contact.general_email.value', 'changed@example.test')
            // Verified toggle is still on from before: it must NOT keep the new value verified.
            ->call('save')
            ->assertNotified('Verification removed for 1 changed value(s)')
            ->assertSet('statuses', fn ($st) => $st['contact.general_email'] === 'needs_reverification')
            ->assertSee('changed since they were verified');

        $s = SiteSetting::where('key', 'general_email')->firstOrFail();
        expect($s->is_verified)->toBeFalse()
            ->and($s->verification_reset_at)->not->toBeNull()
            ->and($this->getJson('/api/v1/site/settings')->json('data.contact'))->toBe([]);
    });

    it('refuses to verify a value in the same save that changes it, then allows a separate verification', function () {
        $this->actingAs(adminWithMfa(Role::Administrator));
        verifiedEmail();

        Livewire::test(ContactDetails::class)
            ->set('data.contact.general_email.value', 'changed@example.test')
            ->set('data.contact.general_email.is_verified', true)
            ->call('save');
        expect(SiteSetting::where('key', 'general_email')->first()->is_verified)->toBeFalse();

        Livewire::test(ContactDetails::class)
            ->set('data.contact.general_email.is_verified', true)
            ->call('save')
            ->assertSet('statuses', fn ($st) => $st['contact.general_email'] === 'published');

        $s = SiteSetting::where('key', 'general_email')->first();
        expect($s->is_verified)->toBeTrue()->and($s->verification_reset_at)->toBeNull()
            ->and($this->getJson('/api/v1/site/settings')->json('data.contact.general_email'))->toBe('changed@example.test');
    });

    it('enforces the rule at model level, not just in the UI', function () {
        $s = verifiedEmail();
        $s->update(['value' => 'x@example.test', 'is_verified' => true]);

        expect($s->fresh()->is_verified)->toBeFalse()->and($s->fresh()->verification_reset_at)->not->toBeNull();
    });

    it('keeps the separate verify permission: an editor change unpublishes but cannot re-verify', function () {
        verifiedEmail();
        $this->actingAs($user = adminWithMfa(Role::ContentManager));
        $user->givePermissionTo('settings.update');

        Livewire::test(ContactDetails::class)
            ->set('data.contact.general_email.value', 'editor@example.test')
            ->call('save');
        Livewire::test(ContactDetails::class)
            ->set('data.contact.general_email.is_verified', true)
            ->call('save');

        expect(SiteSetting::where('key', 'general_email')->first()->is_verified)->toBeFalse();
    });

    it('lets internal keys be verified but never published', function () {
        $this->actingAs(adminWithMfa(Role::Administrator));
        Livewire::test(CompanyInformation::class)->set('data.system.enquiry_notification_email.value', 'team@example.test')->call('save');
        Livewire::test(CompanyInformation::class)->set('data.system.enquiry_notification_email.is_verified', true)->call('save');

        expect(SettingsRegistry::verifiedValue('system', 'enquiry_notification_email'))->toBe('team@example.test')
            ->and($this->getJson('/api/v1/site/settings')->getContent())->not->toContain('team@example.test');
    });
});

describe('pages and navigation', function () {
    it('creates a draft page and audits it', function () {
        $this->actingAs($user = adminWithMfa(Role::ContentManager));

        Livewire::test(CreateContentPage::class)
            ->fillForm(['title' => 'Company history', 'slug' => 'company-history', 'status' => 'draft'])
            ->call('create')
            ->assertHasNoFormErrors();

        $page = Page::where('slug', 'company-history')->firstOrFail();
        expect($page->created_by)->toBe($user->id)
            ->and(AuditLog::where('event', 'page.created')->where('auditable_id', $page->id)->exists())->toBeTrue();
    });

    it('rejects reserved and malformed slugs', function () {
        $this->actingAs(adminWithMfa(Role::ContentManager));

        Livewire::test(CreateContentPage::class)->fillForm(['title' => 'X', 'slug' => 'admin', 'status' => 'draft'])->call('create')->assertHasFormErrors(['slug']);
        Livewire::test(CreateContentPage::class)->fillForm(['title' => 'X', 'slug' => '../etc', 'status' => 'draft'])->call('create')->assertHasFormErrors(['slug']);
    });

    it('creates navigation items and rejects unsafe URLs', function () {
        $this->actingAs(adminWithMfa(Role::ContentManager));
        $menu = NavigationMenu::where('key', 'header')->first();

        Livewire::test(CreateNavigationItem::class)
            ->fillForm(['navigation_menu_id' => $menu->id, 'label' => 'Bad', 'link_type' => 'url', 'url' => 'javascript:alert(1)'])
            ->call('create')
            ->assertHasFormErrors(['url']);

        Livewire::test(CreateNavigationItem::class)
            ->fillForm(['navigation_menu_id' => $menu->id, 'label' => 'Docs', 'link_type' => 'url', 'url' => '/docs', 'is_visible' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        expect(NavigationItem::where('label', 'Docs')->exists())->toBeTrue();
    });
});

describe('administrator management', function () {
    it('lists administrators for users with permission', function () {
        $this->actingAs(adminWithMfa(Role::Administrator));
        Livewire::test(ListUsers::class)->assertOk();
    });

    it('creates an administrator with a role and audits the role grant', function () {
        $this->actingAs(adminWithMfa());

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'New Person', 'email' => 'NEW@Example.test', 'password' => 'Str0ng-Password!x', 'roles' => [Spatie\Permission\Models\Role::findByName('viewer')->id]])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'new@example.test')->firstOrFail();
        expect($user->hasRole('viewer'))->toBeTrue()
            ->and(AuditLog::where('event', 'access.user_roles_changed')->where('auditable_id', $user->id)->exists())->toBeTrue()
            ->and(AuditLog::where('event', 'user.created')->where('auditable_id', $user->id)->first()->new_values['password'])->toBe('[redacted]');
    });

    it('rejects weak passwords', function () {
        $this->actingAs(adminWithMfa());
        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Weak', 'email' => 'weak@example.test', 'password' => 'password', 'roles' => [Spatie\Permission\Models\Role::findByName('viewer')->id]])
            ->call('create')
            ->assertHasFormErrors(['password']);
    });

    it('deactivates an administrator, ends their sessions and audits it', function () {
        $this->actingAs(adminWithMfa(Role::Administrator));
        $target = admin(Role::Viewer);
        DB::table('sessions')->insert(['id' => 'sess-1', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);

        Livewire::test(ListUsers::class)->callTableAction('deactivate', $target);

        expect($target->fresh()->is_active)->toBeFalse()
            ->and(DB::table('sessions')->where('user_id', $target->id)->count())->toBe(0)
            ->and(AuditLog::where('event', 'user.updated')->where('auditable_id', $target->id)->exists())->toBeTrue();
    });
});

describe('provisioning command', function () {
    it('creates a super administrator with a generated password', function () {
        $this->artisan('whizzonby:create-admin', ['--name' => 'First Admin', '--email' => 'first@example.test', '--generate-password' => true, '--no-interaction' => true])
            ->assertSuccessful();

        $user = User::where('email', 'first@example.test')->firstOrFail();
        expect($user->isSuperAdministrator())->toBeTrue()
            ->and(AuditLog::where('event', 'admin.provisioned_via_cli')->exists())->toBeTrue();
    });

    it('refuses duplicate emails', function () {
        admin(Role::Viewer, ['email' => 'dupe@example.test']);
        $this->artisan('whizzonby:create-admin', ['--name' => 'X', '--email' => 'dupe@example.test', '--generate-password' => true, '--no-interaction' => true])
            ->assertFailed();
    });
});

describe('development seeder', function () {
    it('refuses to run in production', function () {
        app()->detectEnvironment(fn () => 'production');
        expect(fn () => (new DevelopmentSeeder)->run())->toThrow(RuntimeException::class);
    });

    it('seeds only unverified, unpublished branding and no company facts', function () {
        $this->seed(DevelopmentSeeder::class);

        expect(SiteSetting::where('is_verified', true)->count())->toBe(0)
            ->and(SiteSetting::whereIn('group', ['legal', 'contact', 'company'])->count())->toBe(0)
            ->and($this->getJson('/api/v1/site/settings')->json('data.branding'))->toBe([]);
    });
});

describe('roles and audit log screens', function () {
    it('edits a role\'s permissions, clears the permission cache and audits it', function () {
        $this->actingAs(adminWithMfa());
        $role = Spatie\Permission\Models\Role::findByName('viewer', 'web');
        $auditPerm = Permission::findByName('audit_logs.view', 'web');

        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->assertFormFieldExists('permissions')
            ->fillForm(['permissions' => [...$role->permissions->pluck('id')->all(), $auditPerm->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($role->fresh()->hasPermissionTo('audit_logs.view'))->toBeTrue()
            ->and(AuditLog::where('event', 'access.role_permissions_updated')->exists())->toBeTrue();
    });

    it('filters audit logs by date', function () {
        $this->actingAs(adminWithMfa());
        app(AuditLogger::class)->record('test.recent');

        Livewire::test(ListAuditLogs::class)
            ->filterTable('created_at', ['from' => now()->addDay()->toDateString(), 'until' => null])
            ->assertCountTableRecords(0)
            ->filterTable('created_at', ['from' => now()->subDay()->toDateString(), 'until' => null])
            ->assertCanSeeTableRecords(AuditLog::where('event', 'test.recent')->get());
    });
});
