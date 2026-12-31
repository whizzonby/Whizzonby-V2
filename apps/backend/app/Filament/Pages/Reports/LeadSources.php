<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Crm\ReportPage;
use App\Modules\BusinessDevelopment\Reporting\Reports;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** Reports → Lead Sources: where leads come from and how many convert. */
class LeadSources extends ReportPage
{
    protected static ?int $navigationSort = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFunnel;

    protected static ?string $navigationLabel = 'Lead Sources';

    protected static ?string $slug = 'reports/lead-sources';

    protected function sections(): array
    {
        $r = app(Reports::class);
        $p = $this->period();
        $rows = $r->leadSources($p['from'], $p['until'], $this->staffId());
        $created = array_sum(array_column($rows, 'created'));
        $converted = array_sum(array_column($rows, 'converted'));

        return [
            ['title' => 'Leads created in the period, by source', 'headers' => ['Source', 'Created', 'Qualified (now)', 'Converted (now)', 'Disqualified (now)', 'Conversion rate'],
                'rows' => [...array_map(fn ($s) => [$s['source'], $s['created'], $s['qualified'], $s['converted'], $s['disqualified'], self::rate($s['conversion_rate'])], $rows),
                    ['All sources', $created, array_sum(array_column($rows, 'qualified')), $converted, array_sum(array_column($rows, 'disqualified')), self::rate(Reports::rate($converted, $created))]]],
            ['title' => 'Open leads by status (now)', 'headers' => ['Status', 'Leads'],
                'rows' => array_map(fn ($k, $v) => [$k, $v], array_keys($r->openLeads()), $r->openLeads())],
        ];
    }

    protected function definitions(): array
    {
        return [
            'Leads are counted by the date they were created. Qualified, converted and disqualified show their status today.',
            'Conversion rate = leads now Converted ÷ leads created in the period (same source). Shown as "Not available" when no leads were created.',
            'Leads are created by people or by converting an enquiry; document requests and unrelated enquiries never create leads automatically.',
        ];
    }
}
