<?php

namespace App\Filament\Pages\Analytics;

use App\Filament\Marketing\AnalyticsReportPage;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/** Analytics → Content performance: Insights views and what they lead to. */
class ContentReport extends AnalyticsReportPage
{
    protected static ?int $navigationSort = 50;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static ?string $navigationLabel = 'Content performance';

    protected static ?string $slug = 'analytics/content';

    protected function sections(): array
    {
        ['from' => $f, 'until' => $u] = $this->period();
        $r = $this->reports();
        $fromArticles = DB::table('enquiries')->where('status', '!=', 'spam')->whereBetween('created_at', [$f, $u])
            ->whereRaw("attribution::text like '%/insights/%'")->count();

        return [
            ['title' => 'Article views', 'headers' => ['Article', 'Views'], 'rows' => self::rows($r->events('article_view', $f, $u, 'subject')),
                'note' => 'Total article views: '.$this->measured($r->total('article_view', $f, $u)).'.'],
            ['title' => 'What content leads to', 'headers' => ['Measure', 'Value'], 'rows' => [
                ['Enquiries whose recorded landing page was an article', number_format($fromArticles)],
                ['Newsletter subscribers who joined from an article (all time)', number_format(DB::table('newsletter_subscribers')->where('source', 'article')->where('status', 'subscribed')->count())],
            ]],
        ];
    }

    protected function definitions(): array
    {
        return [
            'Article views come from first-party analytics after consent.',
            'An enquiry counts against content only when its recorded landing page (first or last touch, captured with consent) was an Insights article.',
        ];
    }
}
