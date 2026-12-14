<?php

namespace Database\Seeders;

use App\Modules\Content\Models\NavigationItem;
use App\Modules\Content\Models\NavigationMenu;
use App\Modules\Content\Models\Page;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Role;
use App\Modules\Settings\Models\SiteSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * DEVELOPMENT-ONLY sample data.
 *
 *   php artisan db:seed --class=DevelopmentSeeder
 *
 * - Refuses to run when APP_ENV=production.
 * - Every record is clearly marked "[DEV]" or uses the reserved example.test domain.
 * - Contains NO company facts: no registration numbers, addresses, clients, statistics or
 *   claims. Branding entries come from the Sprint 1 specification's proposed (unverified)
 *   positioning and are left unverified, so the public API won't publish them until an
 *   administrator verifies them.
 */
class DevelopmentSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DevelopmentSeeder must never run in production.');
        }

        // No password is committed to the repository. Set DEV_SEED_PASSWORD in your local .env,
        // or a random one is generated for this run and printed once.
        $password = (string) env('DEV_SEED_PASSWORD', '');
        $generated = $password === '';
        if ($generated) {
            $password = Str::password(20);
        }

        $this->call(DatabaseSeeder::class);

        // One development account per built-in role, all sharing a password that only works locally.
        foreach (Role::cases() as $role) {
            $user = User::firstOrCreate(
                ['email' => "{$role->value}@example.test"],
                ['name' => "[DEV] {$role->label()}", 'password' => $password, 'is_active' => true],
            );
            $user->syncRoles([$role->value]);
        }

        if ($generated && $this->command !== null) {
            $this->command->warn('Development accounts (<role>@example.test) created with a generated password (shown once):');
            $this->command->line('  '.$password);
            $this->command->line('  Set DEV_SEED_PASSWORD in apps/backend/.env to choose your own. Existing accounts keep their password.');
        }

        // Proposed branding from the specification. Stored, but NOT verified.
        foreach ([
            'brand_name' => 'Whizzonby',
            'positioning' => 'Technology Consulting & Engineering',
            'tagline' => 'Engineering Technology. Delivering Impact.',
            'logo_alt_text' => 'Whizzonby',
        ] as $key => $value) {
            SiteSetting::firstOrCreate(['group' => 'branding', 'key' => $key], ['value' => $value, 'is_public' => true, 'is_verified' => false]);
        }

        $page = Page::firstOrCreate(['slug' => 'dev-sample-page'], [
            'title' => '[DEV] Sample page',
            'summary' => 'Development fixture used to exercise page and navigation management.',
            'body' => '<p>This page exists only in local development.</p>',
            'status' => Page::STATUS_DRAFT,
        ]);

        $header = NavigationMenu::where('key', NavigationMenu::HEADER)->firstOrFail();
        $footer = NavigationMenu::where('key', NavigationMenu::FOOTER)->firstOrFail();

        // Visible but linked to a DRAFT page, so it must NOT appear publicly (shows the publish gate working).
        NavigationItem::firstOrCreate(
            ['navigation_menu_id' => $header->id, 'label' => '[DEV] Sample page'],
            ['link_type' => NavigationItem::LINK_PAGE, 'page_id' => $page->id, 'is_visible' => true, 'sort_order' => 10],
        );

        // Links only to routes that exist in development, to exercise the header, mega menu and mobile navigation.
        NavigationItem::firstOrCreate(
            ['navigation_menu_id' => $header->id, 'label' => 'Capabilities'],
            ['link_type' => NavigationItem::LINK_URL, 'url' => '/#capabilities', 'is_visible' => true, 'sort_order' => 20],
        );
        $ds = NavigationItem::firstOrCreate(
            ['navigation_menu_id' => $header->id, 'label' => '[DEV] Design system'],
            ['link_type' => NavigationItem::LINK_URL, 'url' => '/dev/components', 'is_visible' => true, 'sort_order' => 30],
        );
        foreach ([['Colour', '#colour'], ['Typography', '#type'], ['Buttons', '#buttons'], ['Forms', '#forms']] as $i => [$label, $anchor]) {
            NavigationItem::firstOrCreate(
                ['navigation_menu_id' => $header->id, 'parent_id' => $ds->id, 'label' => $label],
                ['link_type' => NavigationItem::LINK_URL, 'url' => "/dev/components{$anchor}", 'is_visible' => true, 'sort_order' => $i],
            );
        }
        NavigationItem::firstOrCreate(
            ['navigation_menu_id' => $footer->id, 'label' => '[DEV] Component showcase'],
            ['link_type' => NavigationItem::LINK_URL, 'url' => '/dev/components', 'is_visible' => true],
        );
    }
}
