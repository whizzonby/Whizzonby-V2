<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\Crm\CommercialValueWidget;
use App\Filament\Widgets\Crm\ExecutiveStatsWidget;
use App\Filament\Widgets\Crm\MyTasksWidget;
use App\Filament\Widgets\PlatformStatusWidget;
use App\Filament\Widgets\RecentActivityWidget;
use App\Filament\Widgets\RecentEnquiriesWidget;
use App\Modules\Identity\Permission;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * Executive dashboard (Sprint 5 §7). Every figure comes from records in this platform. There are
 * no growth percentages, no demo statistics and no invoiced revenue or cash figures (the platform
 * has no source for them). Estimates, quotes, awarded and contracted values are kept apart, each
 * per currency. Widgets are shown only to users allowed to see the underlying records.
 */
class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static string|\UnitEnum|null $navigationGroup = 'Overview';

    protected static ?string $title = 'Executive Dashboard';

    protected static ?string $navigationLabel = 'Executive Dashboard';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(Permission::DashboardView->value);
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->columns(['md' => 3])->schema([
                Select::make('period')->label('Period')->native(false)->default('30')->live()
                    ->selectablePlaceholder(false)
                    ->options(['7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days', '365' => 'Last 12 months', 'custom' => 'Custom range']),
                DatePicker::make('from')->visible(fn (Get $get) => $get('period') === 'custom'),
                DatePicker::make('until')->visible(fn (Get $get) => $get('period') === 'custom'),
            ]),
        ]);
    }

    public function getWidgets(): array
    {
        return [
            ExecutiveStatsWidget::class,
            CommercialValueWidget::class,
            MyTasksWidget::class,
            RecentEnquiriesWidget::class,
            RecentActivityWidget::class,
            PlatformStatusWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return ['md' => 2];
    }
}
