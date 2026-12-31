<?php

namespace App\Filament\Resources\Insights\Articles\RelationManagers;

use App\Modules\Insights\Enums\ArticleStatus;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Editorial and approval history (append-only). */
class EventsRelationManager extends RelationManager
{
    protected static string $relationship = 'events';

    protected static ?string $title = 'Editorial history';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->paginated([10, 25])->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('j M Y, H:i'),
                TextColumn::make('action')->formatStateUsing(fn (string $state) => ucfirst(str_replace('_', ' ', $state)))->weight('medium'),
                TextColumn::make('to_status')->label('Status')->formatStateUsing(fn (?string $state) => $state ? ArticleStatus::from($state)->label() : null),
                TextColumn::make('user.name')->label('By')->placeholder('System'),
                TextColumn::make('note')->wrap()->placeholder('—'),
            ]);
    }
}
