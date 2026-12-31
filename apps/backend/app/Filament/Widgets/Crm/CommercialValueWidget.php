<?php

namespace App\Filament\Widgets\Crm;

use App\Modules\BusinessDevelopment\Reporting\Forecasts;
use App\Modules\Commercial\Enums\QuotationStatus;
use App\Modules\Commercial\Models\Quotation;
use App\Modules\Commercial\Money;
use App\Modules\Identity\Permission;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

/**
 * Commercial values, kept apart by meaning and per currency (spec §7, §31):
 * estimated (open pipeline), weighted forecast, quoted (issued quotations), awarded/contracted
 * (executed contracts). Invoiced revenue and cash received are not known to this platform and
 * are shown as such, never as figures. Visible only with commercial.financials.view.
 */
class CommercialValueWidget extends Widget
{
    use InteractsWithPageFilters;

    protected string $view = 'filament.widgets.crm.commercial-value';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 2;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can(Permission::CommercialFinancialsView->value);
    }

    /** @return array<string,mixed> */
    protected function getViewData(): array
    {
        $period = DashboardPeriod::resolve($this->pageFilters);
        $f = app(Forecasts::class)->summary();
        $quoted = Money::totalsByCurrency(Quotation::query()->whereIn('status', [QuotationStatus::Issued->value, QuotationStatus::Accepted->value])
            ->get(['total', 'currency'])->map(fn ($q) => [(string) $q->total, $q->currency]));

        return [
            'rows' => [
                ['label' => 'Estimated opportunity value', 'note' => 'Open opportunities with an estimate. Not a commitment.', 'values' => $f['open']],
                ['label' => 'Weighted pipeline (forecast)', 'note' => 'Estimate × the probability someone assigned. An assumption, not a prediction.', 'values' => $f['weighted']],
                ['label' => 'Quoted value', 'note' => 'Quotations issued or accepted.', 'values' => $quoted],
                ['label' => 'Contracted value', 'note' => 'Contracts recorded as executed, active or completed, executed in the '.$period['label'].'.',
                    'values' => app(Forecasts::class)->confirmedContracts(['from' => $period['from']->toDateString(), 'until' => $period['until']->toDateString()])],
            ],
            'counts' => $f['counts'],
            'format' => fn (string $amount, string $currency) => Money::format($amount, $currency),
        ];
    }
}
