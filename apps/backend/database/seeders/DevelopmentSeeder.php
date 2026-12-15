<?php

namespace Database\Seeders;

use App\Modules\Content\Models\NavigationItem;
use App\Modules\Content\Models\NavigationMenu;
use App\Modules\Content\Models\Page;
use App\Modules\Enquiries\EnquiryStatus;
use App\Modules\Enquiries\Models\Enquiry;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Role;
use App\Modules\Settings\Models\SiteSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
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
        $password = (string) config('whizzonby.dev_seed_password', '');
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

        // Remove Sprint 1 development navigation fixtures: Sprint 2 has real navigation.
        NavigationItem::query()->where('label', 'like', '[DEV]%')->orWhere(fn ($q) => $q->where('label', 'Capabilities')->where('url', '/#capabilities'))->get()
            ->each(fn (NavigationItem $i) => $i->delete());

        // Real website content (services, draft legal notices, industries, private portfolio drafts, navigation).
        $this->call(ContentSeeder::class);

        // Sprint 3: labelled placeholder images on the private portfolio drafts (never publishable),
        // so administrators can preview layouts. Published "[DEV FIXTURE]" records are opt-in:
        //   php artisan portfolio:fixtures --publish   (used by the end-to-end tests)
        Artisan::call('portfolio:fixtures', ['--images' => true]);

        // Visible but linked to a DRAFT page, so it must NOT appear publicly (shows the publish gate working).
        $header = NavigationMenu::where('key', NavigationMenu::HEADER)->firstOrFail();
        NavigationItem::firstOrCreate(
            ['navigation_menu_id' => $header->id, 'label' => '[DEV] Sample page'],
            ['link_type' => NavigationItem::LINK_PAGE, 'page_id' => $page->id, 'is_visible' => true, 'sort_order' => 95],
        );

        // A few clearly labelled sample enquiries so the dashboard and enquiry screens can be exercised.
        if (Enquiry::query()->count() === 0) {
            Enquiry::factory()->count(4)->create();
            Enquiry::factory()->status(EnquiryStatus::UnderReview)->count(2)->create();
            Enquiry::factory()->status(EnquiryStatus::Responded)->create();
        }
    }
}
