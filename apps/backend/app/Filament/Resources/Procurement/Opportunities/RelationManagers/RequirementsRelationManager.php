<?php

namespace App\Filament\Resources\Procurement\Opportunities\RelationManagers;

use App\Filament\Procurement\ProcurementUi;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\RequirementCategory;
use App\Modules\Procurement\Enums\RequirementStatus;
use App\Modules\Procurement\Models\OpportunityRequirement;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Requirements taken from the tender documents (spec §31), with their source, owner and
 * progress. Nothing here is ever marked as met automatically.
 */
class RequirementsRelationManager extends RelationManager
{
    protected static string $relationship = 'requirements';

    protected static ?string $title = 'Tender requirements';

    public function isReadOnly(): bool
    {
        return ! ProcurementUi::can(Permission::OpportunitiesManage);
    }

    public function form(Schema $schema): Schema
    {
        $tz = fn () => $this->getOwnerRecord()->getAttribute('deadline_timezone') ?: 'Europe/London';

        return $schema->columns(2)->components([
            TextInput::make('title')->required()->maxLength(200)->columnSpanFull(),
            Textarea::make('description')->maxLength(4000)->rows(2)->columnSpanFull(),
            Toggle::make('is_mandatory')->label('Mandatory')->default(true),
            Select::make('category')->options(RequirementCategory::options())->required()->native(false),
            TextInput::make('source_document')->maxLength(200)->placeholder('e.g. Invitation to Tender, Annex B'),
            TextInput::make('source_reference')->label('Section or page')->maxLength(120),
            ProcurementUi::responsibleSelect('responsible_user_id', Permission::OpportunitiesView),
            Select::make('status')->options(RequirementStatus::options())->required()->native(false)->default(RequirementStatus::NotStarted->value),
            Select::make('procurement_document_id')->label('Relevant procurement document')->relationship('document', 'title')->searchable()->preload()->nullable(),
            DateTimePicker::make('due_at')->label('Internal due date')->seconds(false)->timezone($tz)->helperText(fn () => 'Time in '.$tz().'.'),
            Textarea::make('evidence')->label('Supporting evidence')->maxLength(1000)->rows(2)->columnSpanFull(),
            Textarea::make('internal_notes')->maxLength(4000)->rows(2)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->wrap()->weight('medium')->description(fn (OpportunityRequirement $r) => trim(($r->source_document ?? '').' '.($r->source_reference ?? ''))),
                TextColumn::make('category')->badge()->color('gray')->formatStateUsing(fn (RequirementCategory $state) => $state->label()),
                IconColumn::make('is_mandatory')->label('Mandatory')->boolean(),
                TextColumn::make('status')->badge()->formatStateUsing(fn (RequirementStatus $state) => $state->label())
                    ->color(fn (RequirementStatus $state) => match ($state) {
                        RequirementStatus::Met => 'success', RequirementStatus::NotMet => 'danger', RequirementStatus::InProgress => 'info',
                        RequirementStatus::NotApplicable => 'gray', default => 'warning',
                    }),
                TextColumn::make('responsible.name')->label('Responsible')->placeholder('—'),
                TextColumn::make('due_at')->label('Due')->placeholder('—')
                    ->formatStateUsing(fn ($state, OpportunityRequirement $r) => $r->opportunity->localDeadline($r->due_at)),
            ])
            ->filters([
                SelectFilter::make('category')->options(RequirementCategory::options()),
                SelectFilter::make('status')->options(RequirementStatus::options()),
            ])
            ->headerActions([CreateAction::make()->label('Add requirement')])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('No requirements recorded')
            ->emptyStateDescription('List the requirements from the tender documents, with where each one comes from.');
    }
}
