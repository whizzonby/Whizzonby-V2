<?php

namespace App\Filament\Resources\Procurement\Opportunities\RelationManagers;

use App\Filament\Procurement\ProcurementUi;
use App\Filament\Resources\Procurement\Deadlines\DeadlineResource;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\DeadlineKind;
use App\Modules\Procurement\Models\Deadline;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

/**
 * Deadlines for an opportunity (spec §32). Clarification and submission deadlines are kept in
 * step with the opportunity automatically; internal milestones are added here, in the buyer's
 * timezone.
 */
class DeadlinesRelationManager extends RelationManager
{
    protected static string $relationship = 'deadlines';

    protected static ?string $title = 'Deadlines & reminders';

    public function isReadOnly(): bool
    {
        return ! ProcurementUi::can(Permission::OpportunitiesManage);
    }

    public function form(Schema $schema): Schema
    {
        $tz = fn () => $this->getOwnerRecord()->getAttribute('deadline_timezone') ?: 'Europe/London';

        return $schema->columns(2)->components([
            Select::make('kind')->required()->native(false)->options([
                DeadlineKind::InternalReview->value => DeadlineKind::InternalReview->label(),
                DeadlineKind::DocumentPreparation->value => DeadlineKind::DocumentPreparation->label(),
                DeadlineKind::PartnerResponse->value => DeadlineKind::PartnerResponse->label(),
            ]),
            TextInput::make('title')->required()->maxLength(255),
            DateTimePicker::make('due_at')->required()->seconds(false)->timezone($tz)->helperText(fn () => 'Time in '.$tz().'.'),
            ProcurementUi::responsibleSelect('responsible_user_id', Permission::OpportunitiesView),
            CheckboxList::make('reminder_offsets')->label('Reminders')->columns(5)->columnSpanFull()
                ->options(DeadlineResource::offsetOptions())
                ->helperText('Leave empty to use the default reminder schedule.'),
        ]);
    }

    public function table(Table $table): Table
    {
        return DeadlineResource::deadlineTable($table, false)
            ->headerActions([CreateAction::make()->label('Add milestone')->mutateDataUsing(fn (array $data) => $data + [
                'timezone' => $this->getOwnerRecord()->getAttribute('deadline_timezone') ?: 'Europe/London',
                'is_managed' => false,
            ])])
            ->recordActions([
                EditAction::make()->visible(fn (Deadline $record) => ! $record->is_managed),
                DeleteAction::make()->visible(fn (Deadline $record) => ! $record->is_managed),
            ]);
    }
}
