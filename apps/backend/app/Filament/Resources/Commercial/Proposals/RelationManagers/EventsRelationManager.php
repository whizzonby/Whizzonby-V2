<?php

namespace App\Filament\Resources\Commercial\Proposals\RelationManagers;

use App\Modules\Commercial\Enums\ProposalStatus;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Approval and lifecycle history, including self-approval notes (append-only). */
class EventsRelationManager extends RelationManager
{
    protected static string $relationship = 'events';

    protected static ?string $title = 'Approval history';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->paginated([10, 25])->columns([
            TextColumn::make('created_at')->label('When')->dateTime('j M Y, H:i'),
            TextColumn::make('action')->formatStateUsing(fn (string $state) => ucfirst(str_replace('_', ' ', $state)))->weight('medium'),
            TextColumn::make('to_status')->label('Status')->badge()
                ->formatStateUsing(fn (string $state) => ProposalStatus::from($state)->label())->color(fn (string $state) => ProposalStatus::from($state)->color()),
            TextColumn::make('version.version_number')->label('Version')->formatStateUsing(fn ($state) => $state ? "v{$state}" : null)->placeholder('—'),
            TextColumn::make('user.name')->label('By')->placeholder('System'),
            TextColumn::make('note')->wrap()->placeholder('—'),
        ]);
    }
}
