<?php

namespace App\Filament\Pages\Analytics;

use App\Filament\Marketing\AnalyticsReportPage;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** Analytics → Website performance: most viewed pages and content types. */
class WebsitePerformanceReport extends AnalyticsReportPage
{
    protected static ?int $navigationSort = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?string $navigationLabel = 'Website performance';

    protected static ?string $slug = 'analytics/website';

    protected function sections(): array
    {
        ['from' => $f, 'until' => $u] = $this->period();
        $r = $this->reports();

        return [
            ['title' => 'Most viewed pages', 'headers' => ['Page', 'Page views'], 'rows' => self::rows($r->events('page_view', $f, $u)),
                'note' => 'Total: '.$this->measured($r->total('page_view', $f, $u)).'.'],
            ['title' => 'Service pages', 'headers' => ['Service', 'Views'], 'rows' => self::rows($r->events('service_view', $f, $u, 'subject'))],
            ['title' => 'Industry pages', 'headers' => ['Industry', 'Views'], 'rows' => self::rows($r->events('industry_view', $f, $u, 'subject'))],
            ['title' => 'Case studies', 'headers' => ['Case study', 'Views'], 'rows' => self::rows($r->events('case_study_view', $f, $u, 'subject'))],
        ];
    }

    protected function definitions(): array
    {
        return [
            'Views come from first-party analytics after consent. Admin pages, previews, secure document links and subscription pages are never recorded.',
            'Lighthouse and Core Web Vitals are measured separately (Search Console after launch); this report counts views only.',
        ];
    }
}
