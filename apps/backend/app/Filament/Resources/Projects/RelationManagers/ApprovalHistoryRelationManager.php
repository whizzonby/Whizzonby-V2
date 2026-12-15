<?php

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Modules\Portfolio\Models\ContentApproval;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Publication history (append-only). Shared by projects, case studies and products. */
class ApprovalHistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'approvalHistory';

    protected static ?string $title = 'Publication history';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('j M Y, H:i')->width('11rem'),
                TextColumn::make('action')->formatStateUsing(fn (string $state) => ContentApproval::label($state))->badge()
                    ->color(fn (string $state) => match ($state) {
                        ContentApproval::APPROVED, ContentApproval::PUBLISHED => 'success',
                        ContentApproval::APPROVAL_RESET, ContentApproval::RETURNED => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('user.name')->label('By')->placeholder('System'),
                TextColumn::make('note')->wrap()->placeholder('—'),
            ])
            ->headerActions([])->recordActions([])->toolbarActions([])
            ->emptyStateHeading('No workflow activity yet');
    }
}
