<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Crm\ReportPage;
use App\Modules\BusinessDevelopment\Reporting\Reports;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** Reports → Proposal Performance: submissions and outcomes, plus procurement and partnership counts. */
class ProposalPerformance extends ReportPage
{
    protected static ?int $navigationSort = 30;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static ?string $navigationLabel = 'Proposal Performance';

    protected static ?string $slug = 'reports/proposals';

    protected function sections(): array
    {
        $r = app(Reports::class);
        $p = $this->period();
        $pr = $r->proposals($p['from'], $p['until'], $this->staffId());

        return [
            ['title' => 'Proposals (events recorded in the period)', 'headers' => ['Measure', 'Value'], 'rows' => [
                ['Submitted to clients', $pr['submitted']], ['Accepted', $pr['accepted']], ['Rejected', $pr['rejected']],
                ['Withdrawn', $pr['withdrawn']], ['Expired', $pr['expired']], ['Acceptance rate (accepted ÷ accepted + rejected)', self::rate($pr['acceptance_rate'])],
                ['Awaiting review now', $pr['in_review']],
            ]],
            ['title' => 'Procurement tenders by status (now)', 'headers' => ['Status', 'Tenders'],
                'rows' => array_map(fn ($k, $v) => [ucfirst(str_replace('_', ' ', (string) $k)), $v], array_keys($r->procurement()), $r->procurement())],
            ['title' => 'Partnerships by status (now)', 'headers' => ['Status', 'Partnerships'],
                'rows' => array_map(fn ($k, $v) => [$k, $v], array_keys($r->partnerships()), $r->partnerships())],
        ];
    }

    protected function definitions(): array
    {
        return [
            'Proposal figures count proposals with that event recorded in the period (a proposal counts once per event type).',
            'Acceptance rate = accepted ÷ (accepted + rejected) among proposals decided in the period; withdrawn and expired proposals are listed but not in the rate.',
            'Submission and outcomes are recorded by staff with evidence; nothing is sent or decided automatically.',
        ];
    }
}
