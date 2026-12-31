<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Crm\CrmUi;
use App\Filament\Crm\ReportPage;
use App\Modules\BusinessDevelopment\Reporting\Forecasts;
use App\Modules\Commercial\Money;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

/**
 * Reports → Revenue Forecasts (spec §31). Weighted values are forecasts based on assumed
 * probabilities. Each currency is separate. Confirmed contract value is not invoiced revenue or
 * cash received. Needs commercial.financials.view as well as reports.view.
 */
class RevenueForecast extends ReportPage
{
    protected static ?int $navigationSort = 40;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowTrendingUp;

    protected static ?string $navigationLabel = 'Revenue Forecasts';

    protected static ?string $slug = 'reports/forecast';

    public static function canAccess(): bool
    {
        return parent::canAccess() && CrmUi::can(Permission::CommercialFinancialsView);
    }

    protected function usesPeriod(): bool
    {
        return false;
    }

    protected function sections(): array
    {
        $f = app(Forecasts::class)->summary(['assigned_to' => $this->staffId()]);
        $currencies = array_unique([...array_keys($f['open']), ...array_keys($f['weighted']), ...array_keys($f['confirmed_contracts'])]);
        sort($currencies);
        $cell = fn (array $values, string $c) => isset($values[$c]) ? Money::format($values[$c], $c) : '—';

        $periodRows = [];
        foreach ($f['weighted_by_period'] as $period => $values) {
            foreach ($values as $c => $v) {
                $periodRows[] = [$period === 'unscheduled' ? 'No expected close date' : Carbon::createFromFormat('Y-m', $period)->format('F Y'), $c, Money::format($v, $c)];
            }
        }

        return [
            ['title' => 'Pipeline value by currency', 'headers' => ['Measure', ...$currencies], 'rows' => [
                ['Open opportunity value (estimates)', ...array_map(fn ($c) => $cell($f['open'], $c), $currencies)],
                ['Qualified opportunity value', ...array_map(fn ($c) => $cell($f['qualified'], $c), $currencies)],
                ['Submitted proposal stage', ...array_map(fn ($c) => $cell($f['submitted'], $c), $currencies)],
                ['Negotiation stage', ...array_map(fn ($c) => $cell($f['negotiation'], $c), $currencies)],
                ['Weighted pipeline (forecast)', ...array_map(fn ($c) => $cell($f['weighted'], $c), $currencies)],
                ['Confirmed contract value (executed)', ...array_map(fn ($c) => $cell($f['confirmed_contracts'], $c), $currencies)],
            ], 'note' => "{$f['counts']['open']} open opportunities: {$f['counts']['without_value']} without an estimate and {$f['counts']['without_probability']} without a probability are not included in the weighted figure."],
            ['title' => 'Weighted forecast by expected closing month', 'headers' => ['Expected close', 'Currency', 'Weighted value (forecast)'], 'rows' => $periodRows],
        ];
    }

    protected function definitions(): array
    {
        return [
            'Weighted pipeline = estimated value × the probability someone assigned. Probabilities are assumptions, not statistically validated predictions.',
            'Open value excludes Closed won, Closed lost and Withdrawn opportunities.',
            'Procurement tenders are not counted separately: a tender pursued commercially is represented by its linked opportunity, so it is never counted twice.',
            'Confirmed contract value is the agreed value of contracts recorded as executed, active or completed. It is not invoiced revenue or cash received, which this platform does not track.',
            'Each currency is reported separately; no conversion is applied.',
        ];
    }
}
