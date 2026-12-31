<?php

namespace App\Filament\Resources\Procurement\Opportunities\RelationManagers;

use App\Filament\Resources\Procurement\Opportunities\OpportunityResource;
use App\Modules\Procurement\Enums\OpportunityStatus;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Append-only status and decision history (spec §29). */
class StatusHistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'statusHistory';

    protected static ?string $title = 'Status history';

    public function form(Schema $schema): Schema
    {
        return $schema;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('j M Y, H:i'),
                TextColumn::make('user.name')->label('Who')->placeholder('System'),
                TextColumn::make('from_status')->label('From')->formatStateUsing(fn (?OpportunityStatus $state) => $state?->label())->placeholder('—'),
                TextColumn::make('to_status')->label('To')->badge()->formatStateUsing(fn (OpportunityStatus $state) => $state->label())
                    ->color(fn (OpportunityStatus $state) => OpportunityResource::statusColor($state)),
                TextColumn::make('note')->wrap()->placeholder('—'),
                TextColumn::make('evidence')->wrap()->placeholder('—'),
            ])
            ->emptyStateHeading('No status changes yet');
    }
}
