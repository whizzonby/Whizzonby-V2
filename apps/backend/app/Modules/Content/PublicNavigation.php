<?php

namespace App\Modules\Content;

use App\Modules\Content\Models\NavigationItem;
use App\Modules\Content\Models\NavigationMenu;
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
     * @param  array<int, list<NavigationItem>>  $byParent  items grouped by parent id (0 = root)
     * @return list<array<string,mixed>>
     */
    private function branch(array $byParent, int $parentId, int $depth): array
    {
        $items = [];

        foreach ($byParent[$parentId] ?? [] as $item) {
            $href = $item->resolvedHref();
            if ($href === null) {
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
