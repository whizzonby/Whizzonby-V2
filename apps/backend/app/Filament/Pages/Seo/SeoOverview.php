<?php

namespace App\Filament\Pages\Seo;

use App\Filament\Marketing\MarketingUi;
use App\Modules\Identity\Permission;
use App\Modules\Seo\SeoAudit;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * SEO → Overview and technical checks (spec §40–§41). Coverage of titles, descriptions, sharing
 * images and indexability across every published record, plus the issue list. No rankings,
 * search volumes or scores: those come from Search Console after launch, never invented here.
 */
class SeoOverview extends Page
{
    protected string $view = 'filament.pages.seo.overview';

    protected static string|\UnitEnum|null $navigationGroup = MarketingUi::SEO;

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlassCircle;

    protected static ?string $navigationLabel = 'Overview and checks';

    protected static ?string $title = 'SEO overview and technical checks';

    protected static ?string $slug = 'seo';

    public static function canAccess(): bool
    {
        return MarketingUi::can(Permission::SeoManage);
    }

    /** @return array<string,mixed> */
    protected function getViewData(): array
    {
        ['records' => $records, 'issues' => $issues] = app(SeoAudit::class)->run();
        $n = count($records);
        $pct = fn (int $k) => $n > 0 ? round($k / $n * 100).'%' : 'No published pages';
        $own = fn (string $key) => count(array_filter($records, fn ($r) => $r[$key]));

        return [
            'cards' => [
                ['Published pages checked', (string) $n],
                ['Indexable', $own('indexable').' ('.$pct($own('indexable')).')'],
                ['With a description', count(array_filter($records, fn ($r) => $r['description'] !== '')).' ('.$pct(count(array_filter($records, fn ($r) => $r['description'] !== ''))).')'],
                ['With their own sharing image', $own('og_image').' ('.$pct($own('og_image')).')'],
                ['Errors', (string) count(array_filter($issues, fn ($i) => $i['severity'] === 'error'))],
                ['Warnings', (string) count(array_filter($issues, fn ($i) => $i['severity'] === 'warning'))],
            ],
            'issues' => $issues,
            'frontend' => rtrim((string) config('whizzonby.frontend_url'), '/'),
        ];
    }
}
