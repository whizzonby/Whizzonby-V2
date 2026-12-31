<?php

namespace App\Filament\Resources\Crm\Tasks;

use App\Filament\Crm\CrmUi;
use App\Modules\BusinessDevelopment\Enums\Priority;
use App\Modules\BusinessDevelopment\Enums\TaskStatus;
use App\Modules\BusinessDevelopment\Models\CrmTask;
use App\Modules\BusinessDevelopment\TaskService;
use App\Modules\Identity\Permission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Business Development → Tasks & Follow-ups (spec §18). Everyone sees their own tasks; people
 * with crm.tasks.view_all see the team's. "Overdue" is calculated. Reminders come from the shared
 * deadline engine and are deduplicated. The calendar view is FollowUpCalendar.
 */
class TaskResource extends Resource
{
    protected static ?string $model = CrmTask::class;

    protected static ?string $slug = 'business-development/tasks';

    protected static string|\UnitEnum|null $navigationGroup = CrmUi::BD;

    protected static ?int $navigationSort = 70;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $navigationLabel = 'Tasks & Follow-ups';

    protected static ?string $modelLabel = 'task';

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationBadge(): ?string
    {
        $n = CrmTask::query()->overdue()->where('assigned_to', auth()->id())->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Your overdue tasks';
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with('assignee');
        $user = CrmUi::user();
        if (! $user->canDo(Permission::CrmTasksViewAll) && ! $user->canDo(Permission::CrmTasksManage)) {
            $query->where('assigned_to', $user->id);
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Task')->columnSpan(2)->schema([
                TextInput::make('title')->required()->maxLength(200),
                Textarea::make('description')->rows(3)->maxLength(5000),
            ]),
            Section::make('Due')->columnSpan(1)->schema([
                CrmUi::userSelect('assigned_to', 'Assigned to', Permission::CrmActivitiesView)->required()->default(fn () => auth()->id())
                    ->disabled(fn () => ! CrmUi::can(Permission::CrmTasksManage)),
                DateTimePicker::make('due_at')->label('Due')->required()->seconds(false)->timezone(fn ($get) => $get('due_timezone') ?: 'Europe/London'),
                Select::make('due_timezone')->label('Timezone')->required()->native(false)->searchable()->default('Europe/London')->live()
                    ->options(fn () => array_combine(timezone_identifiers_list(), timezone_identifiers_list())),
                Select::make('priority')->options(Priority::options())->required()->native(false)->default(Priority::Medium->value),
                CheckboxList::make('reminder_offsets')->label('Remind me')->options(['3d' => '3 days before', '1d' => '1 day before', '1h' => '1 hour before'])
                    ->default(['1d', '1h'])->columns(1),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('due_at')
            ->columns([
                TextColumn::make('title')->searchable()->weight('medium')->wrap()->description(fn (CrmTask $t) => $t->description ? mb_strimwidth($t->description, 0, 90, '…') : null),
                TextColumn::make('due_at')->label('Due')->state(fn (CrmTask $t) => $t->dueLabel())->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('due_at', $direction))
                    ->color(fn (CrmTask $t) => $t->isOverdue() ? 'danger' : null)
                    ->description(fn (CrmTask $t) => $t->isOverdue() ? 'Overdue' : null),
                TextColumn::make('status')->badge()->formatStateUsing(fn (TaskStatus $state) => $state->label())->color(fn (TaskStatus $state) => $state->color()),
                TextColumn::make('priority')->formatStateUsing(fn (Priority $state) => $state->label())->toggleable(),
                TextColumn::make('assignee.name')->label('Assigned to')->placeholder('—'),
                TextColumn::make('taskable_type')->label('Related to')->formatStateUsing(fn (?string $state, CrmTask $t) => $state ? class_basename($state).' #'.$t->taskable_id : null)
                    ->placeholder('—')->toggleable(),
            ])
            ->filters([
                Filter::make('mine')->label('My tasks')->toggle()->default()->query(fn (Builder $query) => $query->where('assigned_to', auth()->id())),
                Filter::make('open')->label('Open only')->toggle()->default()->query(fn (Builder $query) => $query->scopes('open')),
                Filter::make('overdue')->label('Overdue')->toggle()->query(fn (Builder $query) => $query->scopes('overdue')),
                Filter::make('today')->label('Due today')->toggle()->query(fn (Builder $query) => $query->whereBetween('due_at', [now()->startOfDay(), now()->endOfDay()])),
                Filter::make('upcoming')->label('Due in the next 7 days')->toggle()->query(fn (Builder $query) => $query->whereBetween('due_at', [now(), now()->addDays(7)])),
                SelectFilter::make('assigned_to')->label('Assigned to')->relationship('assignee', 'name')->visible(fn () => CrmUi::can(Permission::CrmTasksViewAll)),
            ])
            ->recordActions([
                Action::make('complete')->label('Complete')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (CrmTask $t) => $t->isOpen() && app(TaskService::class)->canEdit($t, CrmUi::user()))
                    ->schema([Textarea::make('notes')->label('Completion notes')->maxLength(2000)])
                    ->action(fn (CrmTask $record, array $data, $livewire) => CrmUi::run(fn () => app(TaskService::class)->complete($record, CrmUi::user(), $data['notes'] ?? null), 'Task completed', $livewire)),
                Action::make('cancel')->label('Cancel')->icon(Heroicon::OutlinedXMark)->color('gray')
                    ->visible(fn (CrmTask $t) => $t->isOpen() && app(TaskService::class)->canEdit($t, CrmUi::user()))
                    ->schema([Textarea::make('reason')->required()->maxLength(1000)])
                    ->action(fn (CrmTask $record, array $data, $livewire) => CrmUi::run(fn () => app(TaskService::class)->cancel($record, CrmUi::user(), $data['reason']), 'Task cancelled', $livewire)),
                EditAction::make()->visible(fn (CrmTask $t) => $t->isOpen()),
            ])
            ->emptyStateHeading('No tasks here')
            ->emptyStateDescription('Follow-ups you create, or that come from enquiry conversion, appear here.');
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return static::getEloquentQuery();
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return $record instanceof CrmTask ? ['Due' => $record->dueLabel()] : [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTasks::route('/'),
            'create' => Pages\CreateTask::route('/create'),
            'edit' => Pages\EditTask::route('/{record}/edit'),
        ];
    }
}
