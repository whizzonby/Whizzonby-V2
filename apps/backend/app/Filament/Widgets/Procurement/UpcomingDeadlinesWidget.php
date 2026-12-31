<?php

namespace App\Filament\Widgets\Procurement;

use App\Filament\Procurement\ProcurementUi;
use App\Filament\Resources\Procurement\Deadlines\DeadlineResource;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Models\Deadline;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** The next deadlines across every procurement source, in their own timezones. */
class UpcomingDeadlinesWidget extends TableWidget
{
    protected int|string|array $columnSpan = 'full';

    protected static bool $isDiscovered = false;

    protected static ?string $heading = 'Upcoming deadlines (next 60 days)';

    public static function canView(): bool
    {
        return ProcurementUi::can(Permission::OpportunitiesView) || ProcurementUi::can(Permission::ProcurementView);
    }

    public function table(Table $table): Table
    {
        return DeadlineResource::deadlineTable($table, false)
            ->query(Deadline::query()->active()->whereBetween('due_at', [now(), now()->addDays(60)]))
            ->paginated([5])
            ->emptyStateHeading('No deadlines in the next 60 days')
            ->emptyStateDescription('Submission deadlines, renewals and document reviews appear here as they approach.');
    }
}
