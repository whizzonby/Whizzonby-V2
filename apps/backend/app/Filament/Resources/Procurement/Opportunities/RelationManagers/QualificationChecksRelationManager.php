<?php

namespace App\Filament\Resources\Procurement\Opportunities\RelationManagers;

use App\Filament\Procurement\ProcurementUi;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\CheckOutcome;
use App\Modules\Procurement\Enums\QualificationArea;
use App\Modules\Procurement\Models\Opportunity;
use App\Modules\Procurement\Models\QualificationCheck;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Bid qualification checklist (spec §30). Deliberately no score or "eligible" verdict:
 * mandatory checks that are not met or unknown stay highlighted, and the go/no-go decision is
 * recorded by a person.
 */
class QualificationChecksRelationManager extends RelationManager
{
    protected static string $relationship = 'qualificationChecks';

    protected static ?string $title = 'Qualification checklist';

    public function isReadOnly(): bool
    {
        return ! ProcurementUi::can(Permission::OpportunitiesManage);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('area')->options(QualificationArea::options())->required()->native(false),
            Select::make('outcome')->options(CheckOutcome::options())->required()->native(false)->default(CheckOutcome::Unknown->value),
            TextInput::make('question')->label('What the buyer requires')->maxLength(300)->columnSpanFull(),
            Toggle::make('is_mandatory')->label('Mandatory (pass/fail)'),
            TextInput::make('sort_order')->numeric()->default(0),
            Textarea::make('evidence')->label('Supporting evidence')->maxLength(1000)->rows(2)->columnSpanFull(),
            Textarea::make('notes')->maxLength(4000)->rows(2)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('area')->formatStateUsing(fn (QualificationArea $state) => $state->label())->weight('medium')
                    ->description(fn (QualificationCheck $c) => $c->question)->wrap(),
                IconColumn::make('is_mandatory')->label('Mandatory')->boolean(),
                TextColumn::make('outcome')->badge()->formatStateUsing(fn (CheckOutcome $state) => $state->label())
                    ->color(fn (CheckOutcome $state, QualificationCheck $c) => match ($state) {
                        CheckOutcome::Met => 'success',
                        CheckOutcome::NotMet => 'danger',
                        CheckOutcome::Unknown => $c->is_mandatory ? 'danger' : 'warning',
                        CheckOutcome::NotApplicable => 'gray',
                    })
                    ->icon(fn (CheckOutcome $state, QualificationCheck $c) => $c->is_mandatory && in_array($state, [CheckOutcome::NotMet, CheckOutcome::Unknown], true) ? Heroicon::OutlinedExclamationTriangle : null),
                TextColumn::make('evidence')->limit(60)->placeholder('—'),
                TextColumn::make('assessor.name')->label('Assessed by')->placeholder('—'),
            ])
            ->headerActions([
                CreateAction::make()->label('Add check'),
                Action::make('standard')->label('Add standard checklist')->icon(Heroicon::OutlinedListBullet)->color('gray')
                    ->visible(fn () => ProcurementUi::can(Permission::OpportunitiesManage))
                    ->requiresConfirmation()
                    ->modalDescription('Adds one Unknown line for each standard evaluation area that isn\'t already on the checklist. Mark which ones the tender makes mandatory.')
                    ->action(function (RelationManager $livewire) {
                        /** @var Opportunity $o */
                        $o = $livewire->getOwnerRecord();
                        $existing = $o->qualificationChecks()->pluck('area')->map(fn ($a) => $a instanceof QualificationArea ? $a->value : $a)->all();
                        $added = 0;
                        foreach (QualificationArea::cases() as $i => $area) {
                            if (! in_array($area->value, $existing, true)) {
                                $o->qualificationChecks()->create(['area' => $area, 'outcome' => CheckOutcome::Unknown, 'sort_order' => $i]);
                                $added++;
                            }
                        }
                        Notification::make()->title("{$added} checks added")->success()->send();
                    }),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('No checks yet')
            ->emptyStateDescription('Add the standard checklist, then record what this tender requires and whether it is met.');
    }
}
