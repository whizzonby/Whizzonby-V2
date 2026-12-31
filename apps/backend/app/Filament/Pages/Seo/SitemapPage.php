<?php

namespace App\Filament\Pages\Seo;

use App\Filament\Marketing\MarketingUi;
use App\Http\Controllers\Api\V1\ContentController;
use App\Modules\Content\PublicContent;
use App\Modules\Identity\Permission;
use App\Modules\Portfolio\PublicPortfolio;
use App\Modules\Procurement\PublicProcurement;
use App\Modules\Seo\SeoAudit;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * SEO → Sitemap (spec §43): exactly what /sitemap.xml lists (the same API the website reads),
 * and which published pages are left out and why.
 */
class SitemapPage extends Page
{
    protected string $view = 'filament.pages.seo.sitemap';

    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::SEO;

    protected static ?int $navigationSort = 40;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static ?string $navigationLabel = 'Sitemap';

    protected static ?string $slug = 'seo/sitemap';

    public static function canAccess(): bool
    {
        return MarketingUi::can(Permission::SeoManage);
    }

    /** @return array<string,mixed> */
    protected function getViewData(): array
    {
        $response = app(ContentController::class)->sitemap(app(PublicContent::class), app(PublicPortfolio::class), app(PublicProcurement::class));
        $entries = $response->getData(true)['data'] ?? [];
        usort($entries, fn ($a, $b) => strcmp($a['path'], $b['path']));

        return [
            'entries' => $entries,
            'excluded' => array_values(array_filter(app(SeoAudit::class)->records(), fn ($r) => ! $r['in_sitemap'])),
            'frontend' => rtrim((string) config('whizzonby.frontend_url'), '/'),
        ];
    }
}
