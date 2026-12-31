<?php

namespace App\Filament\Pages\Analytics;

use App\Filament\Marketing\AnalyticsReportPage;
use App\Modules\Commercial\Money;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** Analytics → Campaign performance: from landing views to confirmed commercial outcomes. */
class CampaignReport extends AnalyticsReportPage
{
    protected static ?int $navigationSort = 40;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?string $navigationLabel = 'Campaign performance';

    protected static ?string $slug = 'analytics/campaigns';

    protected function sections(): array
    {
        ['from' => $f, 'until' => $u] = $this->period();
        $rows = array_map(fn ($c) => [
            $c['name'], $c['status'], number_format($c['landing_views']), number_format($c['enquiries']),
            $c['enquiry_rate'] === null ? 'Not available' : $c['enquiry_rate'].'%',
            number_format($c['qualified_leads']), number_format($c['opportunities']), number_format($c['proposals_submitted']), number_format($c['won']),
            $c['contract_value'] === [] ? 'None' : collect($c['contract_value'])->map(fn ($v, $cur) => Money::format($v, $cur))->implode('; '),
            $c['budget'] ?? '—',
        ], $this->reports()->campaigns($f, $u));

        return [[
            'title' => 'Campaigns', 'headers' => ['Campaign', 'Status', 'Landing views', 'Enquiries', 'Enquiry rate', 'Qualified leads', 'Opportunities',
                'Proposals submitted', 'Won', 'Confirmed contract value', 'Planned budget'],
            'rows' => $rows,
            'note' => 'Acquisition cost and return are not calculated: the platform records planned budgets, not actual spend.',
        ]];
    }

    protected function definitions(): array
    {
        return [
            'Landing views and enquiries are in the period; leads, opportunities, proposals, wins and contracts are all-time for each campaign.',
            'Enquiry rate = enquiries ÷ landing views (needs measured views).',
            'Confirmed contract value: executed, active or completed contracts on the campaign\'s opportunities, per currency. Not invoiced revenue or cash received.',
            'A tender pursued commercially counts once, through its linked opportunity.',
        ];
    }
}
