<?php

namespace App\Filament\Crm;

use App\Modules\BusinessDevelopment\Reporting\CsvExport;
use App\Modules\BusinessDevelopment\Reporting\Reports;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Permission;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

/**
 * Shared shape of the business development reports (spec §32): period and staff filters, a
 * definitions panel (every metric and denominator), tables, and a permission-controlled,
 * formula-safe CSV export. Real records only; "not available" is shown instead of 0 % when a
 * rate has no denominator.
 */
abstract class ReportPage extends Page
{
    protected string $view = 'filament.pages.reports.report';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::REPORTS;

    public ?string $from = null;

    public ?string $until = null;

    public ?string $staff = null;

    public static function canAccess(): bool
    {
        return CrmUi::can(Permission::ReportsView);
    }

    public function mount(): void
    {
        $p = Reports::period(null, null);
        $this->from = $p['from']->toDateString();
        $this->until = $p['until']->toDateString();
    }

    /** @return list<array{title:string, headers:list<string>, rows:list<list<scalar|null>>, note?:string}> */
    abstract protected function sections(): array;

    /** @return list<string> metric definitions */
    abstract protected function definitions(): array;

    protected function usesPeriod(): bool
    {
        return true;
    }

    /** @return array{from:Carbon, until:Carbon} */
    protected function period(): array
    {
        return Reports::period($this->from, $this->until);
    }

    protected function staffId(): ?int
    {
        return $this->staff ? (int) $this->staff : null;
    }

    public static function rate(?float $rate): string
    {
        return $rate === null ? 'Not available (nothing to compare)' : rtrim(rtrim(number_format($rate, 1), '0'), '.').'%';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Export CSV')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->visible(fn () => CrmUi::can(Permission::ReportsExport))
                ->action(function () {
                    $rows = [];
                    foreach ($this->sections() as $s) {
                        $rows[] = [$s['title']];
                        $rows[] = $s['headers'];
                        foreach ($s['rows'] as $r) {
                            $rows[] = $r;
                        }
                        $rows[] = [];
                    }

                    return app(CsvExport::class)->download(CrmUi::user(), (string) static::getNavigationLabel(), ['Report: '.static::getNavigationLabel(), 'Period: '.$this->from.' to '.$this->until], $rows);
                }),
        ];
    }

    /** @return array<string,mixed> */
    protected function getViewData(): array
    {
        return [
            'sections' => $this->sections(),
            'definitions' => $this->definitions(),
            'usesPeriod' => $this->usesPeriod(),
            'users' => User::query()->active()->orderBy('name')->get()->filter(fn (User $u) => $u->canDo(Permission::CrmLeadsView))->pluck('name', 'id'),
        ];
    }
}
