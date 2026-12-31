<?php

namespace App\Filament\Widgets\Crm;

use App\Filament\Resources\Crm\Tasks\TaskResource;
use App\Modules\BusinessDevelopment\Enums\TaskStatus;
use App\Modules\BusinessDevelopment\Models\CrmTask;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** The signed-in user's open follow-ups, overdue first. */
class MyTasksWidget extends TableWidget
{
    protected static ?string $heading = 'My follow-ups';

    protected int|string|array $columnSpan = 1;

    protected static ?int $sort = 3;

    public static function canView(): bool
    {
        return TaskResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(CrmTask::query()->open()->where('assigned_to', auth()->id())->orderBy('due_at'))
            ->paginated([5])
            ->columns([
                TextColumn::make('title')->wrap()->weight('medium'),
                TextColumn::make('due_at')->label('Due')->state(fn (CrmTask $t) => $t->dueLabel())
                    ->color(fn (CrmTask $t) => $t->isOverdue() ? 'danger' : null)->description(fn (CrmTask $t) => $t->isOverdue() ? 'Overdue' : null),
                TextColumn::make('status')->badge()->formatStateUsing(fn (TaskStatus $state) => $state->label())->color(fn (TaskStatus $state) => $state->color()),
            ])
            ->recordUrl(fn (CrmTask $t) => TaskResource::getUrl('edit', ['record' => $t]))
            ->emptyStateHeading('No open follow-ups')
            ->emptyStateDescription('Tasks assigned to you appear here.');
    }
}
