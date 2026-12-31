<?php

namespace App\Filament\Pages\Crm;

use App\Filament\Crm\CrmUi;
use App\Filament\Widgets\Crm\BusinessDevelopmentStatsWidget;
use App\Filament\Widgets\Crm\MyTasksWidget;
use App\Filament\Widgets\Crm\StaleOpportunitiesWidget;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/** Business Development → Overview: the day-to-day view for the BD team (real records only). */
class BusinessDevelopmentOverview extends Page
{
    protected string $view = 'filament.pages.crm.overview';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::BD;

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?string $navigationLabel = 'Overview';

    protected static ?string $title = 'Business development';

    protected static ?string $slug = 'business-development';

    public static function canAccess(): bool
    {
        return CrmUi::can(Permission::CrmLeadsView) || CrmUi::can(Permission::CrmOpportunitiesView);
    }

    protected function getHeaderWidgets(): array
    {
        return [BusinessDevelopmentStatsWidget::class];
    }

    protected function getFooterWidgets(): array
    {
        return [StaleOpportunitiesWidget::class, MyTasksWidget::class];
    }

    public function getFooterWidgetsColumns(): int|array
    {
        return ['md' => 2];
    }
}
