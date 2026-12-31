<?php

namespace Database\Seeders;

use App\Modules\Content\Models\NavigationItem;
use App\Modules\Content\Models\NavigationMenu;
use App\Modules\Content\Models\Page;
use App\Modules\Content\Models\Service;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Initial editable website content (Sprint 2). Safe in every environment and safe to re-run:
 *
 * - Services: the seven approved services are created and published if missing. Existing services
 *   are NEVER overwritten, so edits made in the admin panel are kept.
 * - Legal notices: created as DRAFT legal pages if missing. They can't be published until approved.
 * - Navigation: the Sprint 2 header and footer structure is created if the menus are empty.
 *   Sections for future sprints (Industries, Our Work, Procurement, Insights) are created
 *   hidden, so no broken links are published.
 *
 *   php artisan db:seed --class=ContentSeeder
 *
 * Contains no company facts (registration numbers, addresses, contacts, clients, statistics).
 */
class ContentSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(NavigationMenusSeeder::class);

        DB::transaction(function () {
            $this->services();
            $this->legalPages();
            $this->navigation();
        });

        // Sprint 3: technologies, industries, private draft portfolio candidates, navigation.
        $this->call(PortfolioSeeder::class);

        // Sprint 4: procurement navigation needs the header and footer built above. Idempotent,
        // so running it after DatabaseSeeder already has is safe.
        $this->call(ProcurementSeeder::class);
    }

    private function services(): void
    {
        $definitions = require __DIR__.'/content/services.php';
        $created = [];

        foreach ($definitions as $order => $def) {
            if (Service::query()->where('slug', $def['slug'])->exists()) {
                continue;
            }
            $service = new Service(collect($def)->except(['related'])->all());
            $service->display_order = ($order + 1) * 10;
            $service->status = Service::STATUS_PUBLISHED;
            $service->save();
            $created[$def['slug']] = $def['related'] ?? [];
        }

        // Related services are linked only for newly created services.
        foreach ($created as $slug => $relatedSlugs) {
            $service = Service::query()->where('slug', $slug)->firstOrFail();
            $ids = Service::query()->whereIn('slug', $relatedSlugs)->pluck('id', 'slug');
            $sync = [];
            foreach ($relatedSlugs as $i => $relatedSlug) {
                if (isset($ids[$relatedSlug])) {
                    $sync[$ids[$relatedSlug]] = ['sort_order' => $i];
                }
            }
            $service->relatedServices()->sync($sync);
        }
    }

    private function legalPages(): void
    {
        $definitions = require __DIR__.'/content/legal.php';

        foreach ($definitions as $def) {
            if (Page::withTrashed()->where('slug', $def['slug'])->exists()) {
                continue;
            }
            Page::query()->create($def + [
                'type' => Page::TYPE_LEGAL,
                'status' => Page::STATUS_DRAFT,
                'legal_review_status' => Page::LEGAL_DRAFT,
            ]);
        }
    }

    private function navigation(): void
    {
        $header = NavigationMenu::query()->where('key', NavigationMenu::HEADER)->firstOrFail();
        $footer = NavigationMenu::query()->where('key', NavigationMenu::FOOTER)->firstOrFail();

        if (! $header->items()->where('label', 'Services')->exists()) {
            $services = $this->item($header, ['label' => 'Services', 'link_type' => NavigationItem::LINK_URL, 'url' => '/services', 'sort_order' => 10, 'is_visible' => true]);
            foreach (Service::query()->orderBy('display_order')->get() as $i => $service) {
                $this->item($header, ['parent_id' => $services->id, 'label' => $service->title, 'link_type' => NavigationItem::LINK_SERVICE, 'service_id' => $service->id, 'sort_order' => $i, 'is_visible' => true]);
            }

            // Prepared for later sprints: hidden until those routes are complete.
            $this->item($header, ['label' => 'Industries', 'link_type' => NavigationItem::LINK_URL, 'url' => '/industries', 'sort_order' => 20, 'is_visible' => false]);
            $this->item($header, ['label' => 'Our Work', 'link_type' => NavigationItem::LINK_URL, 'url' => '/our-work', 'sort_order' => 30, 'is_visible' => false]);

            $company = $this->item($header, ['label' => 'Company', 'link_type' => NavigationItem::LINK_URL, 'url' => '/about', 'sort_order' => 40, 'is_visible' => true]);
            $this->item($header, ['parent_id' => $company->id, 'label' => 'About us', 'link_type' => NavigationItem::LINK_URL, 'url' => '/about', 'sort_order' => 0, 'is_visible' => true]);
            $this->item($header, ['parent_id' => $company->id, 'label' => 'Our approach', 'link_type' => NavigationItem::LINK_URL, 'url' => '/our-approach', 'sort_order' => 1, 'is_visible' => true]);
            $this->item($header, ['parent_id' => $company->id, 'label' => 'Partnerships', 'link_type' => NavigationItem::LINK_URL, 'url' => '/partnerships', 'sort_order' => 2, 'is_visible' => true]);

            $this->item($header, ['label' => 'Procurement', 'link_type' => NavigationItem::LINK_URL, 'url' => '/procurement', 'sort_order' => 50, 'is_visible' => false]);
            $this->item($header, ['label' => 'Insights', 'link_type' => NavigationItem::LINK_URL, 'url' => '/insights', 'sort_order' => 60, 'is_visible' => false]);
            $this->item($header, ['label' => 'Contact us', 'link_type' => NavigationItem::LINK_URL, 'url' => '/contact', 'sort_order' => 90, 'is_visible' => true, 'style' => NavigationItem::STYLE_CTA]);
        }

        if (! $footer->items()->exists()) {
            $this->item($footer, ['label' => 'About us', 'link_type' => NavigationItem::LINK_URL, 'url' => '/about', 'sort_order' => 10, 'is_visible' => true]);
            $this->item($footer, ['label' => 'Our approach', 'link_type' => NavigationItem::LINK_URL, 'url' => '/our-approach', 'sort_order' => 20, 'is_visible' => true]);
            $this->item($footer, ['label' => 'Partnerships', 'link_type' => NavigationItem::LINK_URL, 'url' => '/partnerships', 'sort_order' => 30, 'is_visible' => true]);
            $this->item($footer, ['label' => 'Contact us', 'link_type' => NavigationItem::LINK_URL, 'url' => '/contact', 'sort_order' => 40, 'is_visible' => true]);
            // Legal pages link to the CMS records: shown only once each notice is approved and published.
            foreach (['privacy' => 'Privacy notice', 'cookies' => 'Cookie policy', 'terms' => 'Terms of use', 'accessibility' => 'Accessibility statement'] as $slug => $label) {
                $page = Page::query()->where('slug', $slug)->first();
                if ($page) {
                    $this->item($footer, ['label' => $label, 'link_type' => NavigationItem::LINK_PAGE, 'page_id' => $page->id, 'sort_order' => 100, 'is_visible' => true]);
                }
            }
        }
    }

    /** @param array<string,mixed> $attributes */
    private function item(NavigationMenu $menu, array $attributes): NavigationItem
    {
        return NavigationItem::query()->create(['navigation_menu_id' => $menu->id] + $attributes);
    }
}
