<?php

namespace App\Filament\Pages\Analytics;

use App\Filament\Marketing\AnalyticsReportPage;
use App\Modules\Marketing\Reporting\MarketingReports;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** Analytics → Conversion performance: server-confirmed conversions and rates with real denominators. */
class ConversionReport extends AnalyticsReportPage
{
    protected static ?int $navigationSort = 30;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckBadge;

    protected static ?string $navigationLabel = 'Conversion performance';

    protected static ?string $slug = 'analytics/conversions';

    protected function sections(): array
    {
        ['from' => $f, 'until' => $u] = $this->period();
        $r = $this->reports();
        $views = $r->total('page_view', $f, $u);
        $measured = $r->measurementState() === 'measured';
        $row = function (string $label, string $event) use ($r, $f, $u, $views, $measured) {
            $n = $r->total($event, $f, $u);
            $rate = $measured ? MarketingReports::rate($n, $views) : null;

            return [$label, number_format($n), $rate === null ? 'Not available' : $rate.'%'];
        };
        $nl = $r->newsletter();

        return [
            ['title' => 'Conversions (recorded by the server)', 'headers' => ['Conversion', 'Count', 'Per 100 measured page views'], 'rows' => [
                $row('Project enquiries', 'enquiry_submitted'), $row('Procurement enquiries', 'procurement_enquiry_submitted'),
                $row('Document requests', 'document_request_submitted'), $row('Public document downloads', 'public_document_download'),
                $row('Newsletter confirmations', 'newsletter_confirmation'),
            ], 'note' => 'Page views in the period: '.$this->measured($views).'.'],
            ['title' => 'Newsletter (now)', 'headers' => ['Status', 'Subscribers'],
                'rows' => array_map(fn ($k, $v) => [ucfirst($k), number_format($v)], array_keys($nl), $nl)],
        ];
    }

    protected function definitions(): array
    {
        return [
            'Conversions are counted by the server when it accepts a submission, once each (no double counting), and never for spam.',
            'The rate per 100 measured page views needs measured page views; without them it is "Not available", never 0%. Page views count only visitors who accept analytics while conversions count everyone, so the figure can exceed 100 and is a rough indicator, not a conversion rate.',
            'Newsletter confirmations are completed double opt-ins.',
        ];
    }
}
