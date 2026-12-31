<?php

namespace App\Filament\Resources\Procurement\Deadlines;

use App\Filament\Procurement\ProcurementUi;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\DeadlineKind;
use App\Modules\Procurement\Models\Deadline;
use App\Modules\Procurement\Models\Reminder;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Procurement → Deadlines & Reminders (spec §32). One list of every dated obligation:
 * tender deadlines and milestones, credential, insurance and registration renewals, and
 * document reviews and expiries. Each is shown in its own timezone with its reminder history.
 */
class DeadlineResource extends Resource
{
    protected static ?string $model = Deadline::class;

    protected static ?string $slug = 'procurement/deadlines';

    protected static string|\UnitEnum|null $navigationGroup = ProcurementUi::GROUP;

    protected static ?int $navigationSort = 12;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'Deadlines & Reminders';

    protected static ?string $modelLabel = 'deadline';

    public static function canViewAny(): bool
    {
        return ProcurementUi::can(Permission::OpportunitiesView) || ProcurementUi::can(Permission::ProcurementView);
    }

    /** @return array<string,string> */
    public static function offsetOptions(): array
    {
        return ['30d' => '30 days before', '14d' => '14 days before', '7d' => '7 days before', '3d' => '3 days before', '24h' => '24 hours before'];
    }

    public static function table(Table $table): Table
    {
        return self::deadlineTable($table, true)
            ->filters([
                SelectFilter::make('kind')->label('Type')->options(DeadlineKind::options()),
                TernaryFilter::make('upcoming')->label('Upcoming and active')->default(true)
                    ->queries(
                        true: fn (Builder $q) => $q->whereNull('completed_at')->whereNull('cancelled_at')->where('due_at', '>=', now()),
                        false: fn (Builder $q) => $q->where(fn ($w) => $w->where('due_at', '<', now())->orWhereNotNull('completed_at')->orWhereNotNull('cancelled_at')),
                    ),
            ])
            ->recordActions([self::remindersAction()])
            ->emptyStateHeading('No deadlines')
            ->emptyStateDescription('Deadlines appear here automatically from opportunities, credentials, insurance, registrations and published documents.');
    }

    public static function deadlineTable(Table $table, bool $withSource): Table
    {
        return $table
            ->defaultSort('due_at')
            ->columns(array_values(array_filter([
                TextColumn::make('title')->wrap()->weight('medium'),
                TextColumn::make('kind')->label('Type')->badge()->color('gray')->formatStateUsing(fn (DeadlineKind $state) => $state->label()),
                TextColumn::make('due_at')->label('Due (local time)')->sortable()
                    ->formatStateUsing(fn ($state, Deadline $d) => $d->localDueAt())
                    ->description(fn (Deadline $d) => $d->completed_at ? 'Completed' : ($d->cancelled_at ? 'Cancelled: no reminders' : $d->due_at->diffForHumans()))
                    ->color(fn (Deadline $d) => ! $d->completed_at && ! $d->cancelled_at && $d->due_at->isFuture() && $d->due_at->lte(now()->addDays(7)) ? 'danger' : null),
                TextColumn::make('responsible.name')->label('Responsible')->placeholder('Procurement team'),
                $withSource ? IconColumn::make('is_managed')->label('Automatic')->boolean()->tooltip('Kept in step with its source record') : null,
                TextColumn::make('reminders_count')->label('Reminders sent')->counts(['reminders' => fn (Builder $q) => $q->where('outcome', 'sent')]),
            ])));
    }

    private static function remindersAction(): Action
    {
        return Action::make('reminders')->label('Reminder log')->icon(Heroicon::OutlinedBellAlert)->color('gray')
            ->modalSubmitAction(false)->modalCancelActionLabel('Close')
            ->modalDescription(fn (Deadline $record) => $record->reminders()->get()
                ->map(fn (Reminder $r) => $r->offset_key.' window: '.$r->outcome.' ('.$r->created_at->format('j M Y, H:i').')')
                ->whenEmpty(fn ($c) => $c->push('No reminders yet. Windows: '.implode(', ', $record->reminder_offsets ?: (array) config('whizzonby.procurement.reminder_offsets')).'.'))
                ->implode("\n"));
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListDeadlines::route('/')];
    }
}
