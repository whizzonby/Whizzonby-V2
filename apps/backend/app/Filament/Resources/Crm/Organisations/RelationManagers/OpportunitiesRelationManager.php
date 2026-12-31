<?php

namespace App\Filament\Resources\Crm\Organisations\RelationManagers;

use App\Filament\Crm\CrmUi;
use App\Filament\Resources\Crm\Opportunities\OpportunityResource;
use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Sales opportunities with this organisation (values only for users allowed to see them). */
class OpportunitiesRelationManager extends RelationManager
{
    protected static string $relationship = 'opportunities';

    protected static ?string $title = 'Opportunities';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('reference')->weight('medium'),
                TextColumn::make('title')->wrap(),
                TextColumn::make('stage')->badge()->formatStateUsing(fn (PipelineStage $state) => $state->label())->color(fn (PipelineStage $state) => $state->color()),
                CrmUi::moneyColumn('estimated_value', 'Estimated value'),
                TextColumn::make('expected_close_on')->label('Expected close')->date('j M Y')->placeholder('—'),
            ])
            ->recordUrl(fn (CommercialOpportunity $r) => OpportunityResource::getUrl('view', ['record' => $r]))
            ->emptyStateHeading('No opportunities with this organisation');
    }
}
