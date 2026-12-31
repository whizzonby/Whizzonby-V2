<?php

namespace App\Filament\Pages;

use App\Filament\Procurement\ProcurementUi;
use App\Filament\Widgets\Procurement\ProcurementAttentionWidget;
use App\Filament\Widgets\Procurement\ProcurementStatsWidget;
use App\Filament\Widgets\Procurement\UpcomingDeadlinesWidget;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

/**
 * Procurement → Overview (spec §34). Every figure comes from this platform's database; empty
 * states say what to do next. No fake opportunities or scores.
 */
class ProcurementOverview extends BaseDashboard
{
    protected static string $routePath = 'procurement';

    protected static ?string $title = 'Procurement overview';

    protected static ?string $navigationLabel = 'Overview';

    protected static string|\UnitEnum|null $navigationGroup = ProcurementUi::GROUP;

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    public static function canAccess(): bool
    {
        return ProcurementUi::can(Permission::ProcurementView);
    }

    public function getWidgets(): array
    {
        return [
            ProcurementStatsWidget::class,
            UpcomingDeadlinesWidget::class,
            ProcurementAttentionWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return ['md' => 2];
    }
}
