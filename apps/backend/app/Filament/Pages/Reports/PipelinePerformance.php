<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Crm\ReportPage;
use App\Modules\BusinessDevelopment\Reporting\Reports;
use App\Modules\Commercial\Money;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/** Reports → Pipeline Performance: stage distribution, ageing, won/lost and follow-up completion. */
class PipelinePerformance extends ReportPage
{
    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $navigationLabel = 'Pipeline Performance';

    protected static ?string $slug = 'reports/pipeline';

    protected function sections(): array
    {
        $r = app(Reports::class);
        $p = $this->period();
        $money = fn (array $values) => $values === [] ? 'None recorded' : implode('; ', array_map(fn ($c, $v) => Money::format($v, $c), array_keys($values), $values));
        $wl = $r->wonLost($p['from'], $p['until'], $this->staffId());
        $fu = $r->followUps($p['from'], $p['until'], $this->staffId());

        return [
            ['title' => 'Open pipeline by stage (now)', 'headers' => ['Stage', 'Opportunities', 'Estimated value', 'Without an estimate'],
                'rows' => array_map(fn ($s) => [$s['stage'], $s['count'], $money($s['values']), $s['without_value']], $r->stageDistribution($this->staffId())),
                'note' => 'Values are per currency and never converted. Opportunities without an estimate are counted, not treated as zero.'],
            ['title' => 'Age of open opportunities (now)', 'headers' => ['Age since created', 'Opportunities'],
                'rows' => array_map(fn ($k, $v) => [$k, $v], array_keys($r->ageing($this->staffId())), $r->ageing($this->staffId()))],
            ['title' => 'Won and lost (closed in the period)', 'headers' => ['Measure', 'Value'], 'rows' => [
                ['Won', $wl['won']], ['Lost', $wl['lost']], ['Withdrawn (not in the rate)', $wl['withdrawn']],
                ['Win rate (won ÷ won + lost)', self::rate($wl['win_rate'])], ['Estimated value of won opportunities', $money($wl['won_values'])],
            ]],
            ['title' => 'Most common loss reasons (period)', 'headers' => ['Reason', 'Opportunities'],
                'rows' => array_map(fn ($k, $v) => [$k ?: 'No reason recorded', $v], array_keys($wl['loss_reasons']), $wl['loss_reasons'])],
            ['title' => 'Follow-up completion (tasks due in the period)', 'headers' => ['Measure', 'Value'], 'rows' => [
                ['Due (excluding cancelled)', $fu['due']], ['Completed', $fu['completed']], ['Completed on time', $fu['completed_on_time']],
                ['Still open and overdue', $fu['overdue_open']], ['Cancelled', $fu['cancelled']], ['Completion rate (completed ÷ due)', self::rate($fu['completion_rate'])],
            ]],
        ];
    }

    protected function definitions(): array
    {
        return [
            'Open pipeline: opportunities not Closed won, Closed lost or Withdrawn. On hold is included as its own stage.',
            'Age: whole days since the opportunity was created.',
            'Won and lost use the date the opportunity was closed. Win rate = won ÷ (won + lost); withdrawn opportunities (not pursued) are excluded from the rate.',
            'Follow-up completion uses tasks whose due date falls in the period. Rate = completed ÷ due, excluding cancelled tasks. On time = completed at or before the due time.',
            'When a rate has no denominator it is shown as "Not available", never 0%.',
        ];
    }
}
