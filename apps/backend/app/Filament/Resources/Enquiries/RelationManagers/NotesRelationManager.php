<?php

namespace App\Filament\Resources\Enquiries\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Internal notes: append-only, visible only in the admin panel. */
class NotesRelationManager extends RelationManager
{
    protected static string $relationship = 'notes';

    protected static ?string $title = 'Internal notes';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Textarea::make('body')->label('Note')->required()->maxLength(5000)->rows(4)->columnSpanFull()
                ->helperText('Visible to administrators who can view enquiries. Notes cannot be edited or deleted.'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('body')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('j M Y, H:i')->width('12rem'),
                TextColumn::make('author.name')->label('By')->placeholder('—')->width('12rem'),
                TextColumn::make('body')->label('Note')->wrap(),
            ])
            ->headerActions([CreateAction::make()->label('Add note')])
            ->recordActions([])
            ->toolbarActions([])
            ->emptyStateHeading('No notes yet')
            ->emptyStateDescription('Add a note to record calls, decisions or next steps.');
    }
}
