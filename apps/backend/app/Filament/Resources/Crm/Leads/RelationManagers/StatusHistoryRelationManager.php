<?php

namespace App\Filament\Resources\Crm\Leads\RelationManagers;

use App\Modules\BusinessDevelopment\Enums\LeadStatus;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Append-only lead status history. */
class StatusHistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'statusHistory';

    protected static ?string $title = 'Status history';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->paginated(false)->columns([
            TextColumn::make('created_at')->label('When')->dateTime('j M Y, H:i'),
            TextColumn::make('from_status')->label('From')->formatStateUsing(fn (?LeadStatus $state) => $state?->label())->placeholder('—'),
            TextColumn::make('to_status')->label('To')->badge()->formatStateUsing(fn (LeadStatus $state) => $state->label())->color(fn (LeadStatus $state) => $state->color()),
            TextColumn::make('user.name')->label('By')->placeholder('System'),
            TextColumn::make('note')->wrap()->placeholder('—'),
        ]);
    }
}
