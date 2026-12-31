<?php

namespace App\Modules\Content;

use App\Modules\Content\Models\NavigationItem;
use App\Modules\Content\Models\NavigationMenu;
use App\Modules\Insights\PublicInsights;
use App\Modules\Portfolio\Models\Industry;
use App\Modules\Portfolio\PublicPortfolio;
use App\Modules\Procurement\PublicProcurement;
use Illuminate\Support\Facades\Cache;

/**
 * Builds the public navigation tree. Items that can't be resolved (hidden, unpublished
 * page, unsafe URL) are dropped along with their children, so the public site never
 * links to unfinished content.
 */
class PublicNavigation
{
    public const CACHE_KEY = 'public-navigation:v1';

    /** @return array<string, list<array<string,mixed>>> */
    public function get(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addMinutes(10), fn () => $this->build());
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, list<array<string,mixed>>> */
    private function build(): array
    {
        $menus = NavigationMenu::query()
            ->with(['items' => fn ($q) => $q->with(['page', 'service'])])
            ->get();

        $out = [NavigationMenu::HEADER => [], NavigationMenu::FOOTER => []];

        foreach ($menus as $menu) {
            $byParent = [];
            foreach ($menu->items as $item) {
                $byParent[$item->parent_id ?? 0][] = $item;
            }
            $out[$menu->key] = $this->branch($byParent, 0, 0);
        }

        return $out;
    }

    /**
     * Sprint 3: portfolio and industry routes exist only while they have published content, so a
     * link to an empty portfolio section or an unpublished industry is dropped (never a 404).
     */
    private function routeHasContent(string $href): bool
    {
        $path = parse_url($href, PHP_URL_PATH);
        if (! is_string($path) || str_starts_with($href, 'https://')) {
            return true;
        }
        $snapshot = fn () => app(PublicPortfolio::class)->snapshot();

        return match (true) {
            $path === '/our-work' => $snapshot()['projects'] !== [],
            $path === '/case-studies' => $snapshot()['case_studies'] !== [],
            $path === '/products' => $snapshot()['products'] !== [],
            (bool) preg_match('#^/(our-work|case-studies|products)/([a-z0-9-]+)$#', $path, $m) => isset($snapshot()[match ($m[1]) {
                'our-work' => 'projects', 'case-studies' => 'case_studies', default => 'products',
            }][$m[2]]),
            $path === '/industries' => Industry::query()->published()->exists(),
            // Sprint 6: Insights appears only once at least one article is live.
            $path === '/insights' => app(PublicInsights::class)->hasContent(),
            // Sprint 4: procurement pages that depend on verified or published content.
            in_array($path, ['/procurement/supplier-profile', '/procurement/documents', '/procurement/compliance', '/procurement/document-request'], true) => app(PublicProcurement::class)->overview()['sections'][match ($path) {
                '/procurement/supplier-profile' => 'supplier_profile',
                '/procurement/documents' => 'documents',
                '/procurement/compliance' => 'compliance',
                default => 'document_request',
            }],
            (bool) preg_match('#^/industries/([a-z0-9-]+)$#', $path, $m) => Industry::query()->published()->where('slug', $m[1])->exists(),
            default => true,
        };
    }

    /**
     * @param  array<int, list<NavigationItem>>  $byParent  items grouped by parent id (0 = root)
     * @return list<array<string,mixed>>
     */
    private function branch(array $byParent, int $parentId, int $depth): array
    {
        $items = [];

        foreach ($byParent[$parentId] ?? [] as $item) {
            $href = $item->resolvedHref();
            if ($href === null || ! $this->routeHasContent($href)) {
                continue;
            }

            $items[] = [
                'label' => $item->label,
                'href' => $href,
                'external' => str_starts_with($href, 'https://'),
                'open_in_new_tab' => $item->open_in_new_tab,
                'style' => $item->style,
                // Two levels is enough for the planned mega menu; anything deeper is ignored.
                'children' => $depth < 1 ? $this->branch($byParent, $item->id, $depth + 1) : [],
            ];
        }

        return $items;
    }
}
