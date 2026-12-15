<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\EnquiriesByServiceWidget;
use App\Filament\Widgets\EnquiryStatsWidget;
use App\Filament\Widgets\PlatformStatusWidget;
use App\Filament\Widgets\RecentActivityWidget;
use App\Filament\Widgets\RecentEnquiriesWidget;
use App\Modules\Identity\Permission;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Widgets\AccountWidget;

/**
 * Administration dashboard. It only shows real operational data from this platform's own database.
 * There are deliberately no traffic, revenue, enquiry or contract figures: those modules don't exist yet.
 */
class Dashboard extends BaseDashboard
{
    protected static string|\UnitEnum|null $navigationGroup = 'Overview';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(Permission::DashboardView->value);
    }

    public function getWidgets(): array
    {
        return [
            AccountWidget::class,
            EnquiryStatsWidget::class,
            RecentEnquiriesWidget::class,
            EnquiriesByServiceWidget::class,
            PlatformStatusWidget::class,
            RecentActivityWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return ['md' => 2];
    }
}
