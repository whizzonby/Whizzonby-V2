<?php

namespace Database\Seeders;

use App\Modules\Content\Models\NavigationItem;
use App\Modules\Content\Models\NavigationMenu;
use App\Modules\Content\Models\Service;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Portfolio\Models\Project;
use App\Modules\Portfolio\Models\Technology;
use App\Modules\Portfolio\TechnologyCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 3 content. Safe in every environment and safe to re-run (never overwrites edits):
 *
 * - Technologies: a starter list (no logos, no certification or partner status).
 * - Industries: the seven sector pages, published, with proposed capability-oriented copy.
 * - Projects: the seven portfolio CANDIDATES as private DRAFTS with no publication permissions.
 *   They can't be approved until the owner completes verification (see
 *   docs/content/PORTFOLIO_APPROVAL_REGISTER.md).
 *
 *   php artisan db:seed --class=PortfolioSeeder
 */
class PortfolioSeeder extends Seeder
{
    /** @var list<array{0:string,1:string,2:TechnologyCategory}> */
    private const TECHNOLOGIES = [
        ['PHP', 'php', TechnologyCategory::Language], ['Python', 'python', TechnologyCategory::Language],
        ['TypeScript', 'typescript', TechnologyCategory::Language], ['Dart', 'dart', TechnologyCategory::Language],
        ['React', 'react', TechnologyCategory::Frontend], ['Next.js', 'nextjs', TechnologyCategory::Frontend],
        ['Tailwind CSS', 'tailwind-css', TechnologyCategory::Frontend],
        ['Laravel', 'laravel', TechnologyCategory::Backend], ['Filament', 'filament', TechnologyCategory::Backend],
        ['Flask', 'flask', TechnologyCategory::Backend],
        ['PostgreSQL', 'postgresql', TechnologyCategory::Database], ['MySQL', 'mysql', TechnologyCategory::Database],
        ['Redis', 'redis', TechnologyCategory::Database],
        ['AWS', 'aws', TechnologyCategory::Cloud], ['Linux', 'linux', TechnologyCategory::Cloud],
        ['Docker', 'docker', TechnologyCategory::DevOps], ['Terraform', 'terraform', TechnologyCategory::DevOps],
        ['GitHub Actions', 'github-actions', TechnologyCategory::DevOps], ['Caddy', 'caddy', TechnologyCategory::DevOps],
        ['Nginx', 'nginx', TechnologyCategory::DevOps],
        ['Flutter', 'flutter', TechnologyCategory::Mobile], ['Firebase', 'firebase', TechnologyCategory::Mobile],
        ['scikit-learn', 'scikit-learn', TechnologyCategory::AiMl], ['XGBoost', 'xgboost', TechnologyCategory::AiMl],
        ['SHAP', 'shap', TechnologyCategory::AiMl], ['Streamlit', 'streamlit', TechnologyCategory::AiMl],
        ['WireGuard', 'wireguard', TechnologyCategory::Security],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            $this->technologies();
            $this->industries();
            $this->candidates();
            $this->navigation();
        });
    }

    /**
     * Sprint 3 navigation. Industries becomes visible with the seven sector pages; Our Work gets
     * Case studies and Products. PublicNavigation drops portfolio links while there is no
     * published content, so nothing links to an empty or missing page. Runs once: existing
     * children mean an administrator has already arranged the menu.
     */
    private function navigation(): void
    {
        $header = NavigationMenu::query()->where('key', NavigationMenu::HEADER)->first();
        if ($header === null) {
            return;
        }
        $industries = $header->items()->whereNull('parent_id')->where('url', '/industries')->first();
        if ($industries !== null && ! $industries->children()->exists()) {
            $industries->update(['is_visible' => true]);
            foreach (Industry::query()->orderBy('display_order')->get() as $i => $industry) {
                NavigationItem::query()->create([
                    'navigation_menu_id' => $header->id, 'parent_id' => $industries->id, 'label' => $industry->title,
                    'link_type' => NavigationItem::LINK_URL, 'url' => $industry->publicPath(), 'sort_order' => $i, 'is_visible' => true,
                ]);
            }
        }
        $work = $header->items()->whereNull('parent_id')->where('url', '/our-work')->first();
        if ($work !== null && ! $work->children()->exists()) {
            $work->update(['is_visible' => true]);
            foreach ([['Our work', '/our-work'], ['Case studies', '/case-studies'], ['Products', '/products']] as $i => [$label, $url]) {
                NavigationItem::query()->create([
                    'navigation_menu_id' => $header->id, 'parent_id' => $work->id, 'label' => $label,
                    'link_type' => NavigationItem::LINK_URL, 'url' => $url, 'sort_order' => $i, 'is_visible' => true,
                ]);
            }
        }

        $footer = NavigationMenu::query()->where('key', NavigationMenu::FOOTER)->first();
        if ($footer !== null && ! $footer->items()->where('url', '/industries')->exists()) {
            foreach ([['Industries', '/industries', 25], ['Our work', '/our-work', 26]] as [$label, $url, $order]) {
                NavigationItem::query()->create([
                    'navigation_menu_id' => $footer->id, 'label' => $label, 'link_type' => NavigationItem::LINK_URL,
                    'url' => $url, 'sort_order' => $order, 'is_visible' => true,
                ]);
            }
        }
    }

    private function technologies(): void
    {
        foreach (self::TECHNOLOGIES as [$name, $slug, $category]) {
            Technology::query()->firstOrCreate(['slug' => $slug], ['name' => $name, 'category' => $category]);
        }
    }

    private function industries(): void
    {
        $definitions = require __DIR__.'/content/industries.php';
        foreach ($definitions as $order => $def) {
            if (Industry::withTrashed()->where('slug', $def['slug'])->exists()) {
                continue;
            }
            $industry = new Industry(collect($def)->except('services')->all());
            $industry->display_order = ($order + 1) * 10;
            $industry->status = Industry::STATUS_PUBLISHED;
            $industry->save();
            $industry->services()->sync($this->ordered(Service::query()->whereIn('slug', $def['services'])->pluck('id', 'slug')->all(), $def['services']));
        }
    }

    private function candidates(): void
    {
        $definitions = require __DIR__.'/content/portfolio-candidates.php';
        foreach ($definitions as $order => $def) {
            if (Project::withTrashed()->where('slug', $def['slug'])->exists()) {
                continue;
            }
            $project = new Project(collect($def)->except(['services', 'industries', 'technologies', 'evidence'])->all());
            $project->display_order = ($order + 1) * 10;
            // Never seeded with permissions: the owner must confirm them.
            $project->permission_publish = $project->permission_screenshots = $project->permission_client_identity = false;
            $project->save();

            $project->services()->sync($this->ordered(Service::query()->whereIn('slug', $def['services'])->pluck('id', 'slug')->all(), $def['services']));
            $project->industries()->sync($this->ordered(Industry::query()->whereIn('slug', $def['industries'])->pluck('id', 'slug')->all(), $def['industries']));
            $project->technologies()->sync($this->ordered(Technology::query()->whereIn('slug', $def['technologies'])->pluck('id', 'slug')->all(), $def['technologies']));
            foreach ($def['evidence'] as $evidence) {
                // Recorded as found, never as verified.
                $project->evidence()->create($evidence + ['notes' => 'Recorded during the Sprint 3 read-only evidence review. Not verified.']);
            }
        }
    }

    /**
     * @param  array<string,int>  $ids  slug => id
     * @param  list<string>  $order
     * @return array<int,array{sort_order:int}>
     */
    private function ordered(array $ids, array $order): array
    {
        $sync = [];
        foreach ($order as $i => $slug) {
            if (isset($ids[$slug])) {
                $sync[$ids[$slug]] = ['sort_order' => $i];
            }
        }

        return $sync;
    }
}
