<?php

namespace App\Filament\Resources\Crm\Opportunities\RelationManagers;

use App\Modules\BusinessDevelopment\Enums\CheckOutcome;
use App\Modules\BusinessDevelopment\Enums\QualificationCriterion;
use App\Modules\BusinessDevelopment\Models\QualificationItem;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Commercial qualification checklist (spec §16). Outcomes are recorded per criterion with notes
 * and evidence; the opportunity is qualified only by an authorised decision, never by a score.
 */
class QualificationRelationManager extends RelationManager
{
    protected static string $relationship = 'qualificationItems';

    protected static ?string $title = 'Qualification checklist';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('outcome')->options(CheckOutcome::options())->required()->native(false),
            Textarea::make('notes')->rows(2)->maxLength(2000),
            Textarea::make('evidence')->label('Supporting evidence')->rows(2)->maxLength(2000),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->paginated(false)
            ->columns([
                TextColumn::make('criterion')->formatStateUsing(fn (QualificationCriterion $state) => $state->label())->weight('medium'),
                TextColumn::make('outcome')->badge()->formatStateUsing(fn (CheckOutcome $state) => $state->label())->color(fn (CheckOutcome $state) => $state->color()),
                TextColumn::make('notes')->wrap()->limit(120)->placeholder('—'),
                TextColumn::make('assessor.name')->label('Assessed by')->placeholder('—')
                    ->description(fn (QualificationItem $r) => $r->assessed_at?->format('j M Y')),
            ])
            ->recordActions([EditAction::make()->label('Assess')])
            ->emptyStateHeading('No checklist');
    }
}
