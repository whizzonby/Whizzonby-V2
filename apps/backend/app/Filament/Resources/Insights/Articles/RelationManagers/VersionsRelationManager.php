<?php

namespace App\Filament\Resources\Insights\Articles\RelationManagers;

use App\Modules\Insights\Models\ArticleVersion;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Approved, immutable versions. The live one is marked. */
class VersionsRelationManager extends RelationManager
{
    protected static string $relationship = 'versions';

    protected static ?string $title = 'Version history';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        $owner = $this->getOwnerRecord();

        return $table->paginated(false)->modifyQueryUsing(fn ($query) => $query->with('approver'))
            ->columns([
                TextColumn::make('version_number')->label('Version')->formatStateUsing(fn ($state) => "v{$state}")->weight('medium')
                    ->description(fn (ArticleVersion $r) => $r->id === $owner->getAttribute('live_version_id') ? 'Live on the website' : null),
                TextColumn::make('title')->label('Title')->state(fn (ArticleVersion $r) => $r->snapshot['title'] ?? '—')->wrap(),
                TextColumn::make('approver.name')->label('Approved by')->placeholder('—'),
                TextColumn::make('approved_at')->label('Approved')->dateTime('j M Y, H:i'),
                TextColumn::make('content_hash')->label('Content hash')->limit(12)->fontFamily('mono')->toggleable(isToggledHiddenByDefault: true),
            ])->emptyStateHeading('No approved version yet');
    }
}
