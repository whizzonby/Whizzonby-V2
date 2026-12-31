<?php

namespace App\Filament\Resources\Crm\Opportunities\RelationManagers;

use App\Modules\BusinessDevelopment\Enums\PipelineStage;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Every pipeline stage transition, with who and why (append-only). */
class StageHistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'stageHistory';

    protected static ?string $title = 'Stage history';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->paginated(false)->columns([
            TextColumn::make('created_at')->label('When')->dateTime('j M Y, H:i'),
            TextColumn::make('from_stage')->label('From')->formatStateUsing(fn (?PipelineStage $state) => $state?->label())->placeholder('—'),
            TextColumn::make('to_stage')->label('To')->badge()->formatStateUsing(fn (PipelineStage $state) => $state->label())->color(fn (PipelineStage $state) => $state->color()),
            TextColumn::make('user.name')->label('By')->placeholder('System'),
            TextColumn::make('reason')->wrap()->placeholder('—'),
        ]);
    }
}
