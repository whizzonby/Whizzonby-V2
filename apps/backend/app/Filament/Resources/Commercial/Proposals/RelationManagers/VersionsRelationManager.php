<?php

namespace App\Filament\Resources\Commercial\Proposals\RelationManagers;

use App\Modules\Commercial\Models\ProposalVersion;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Approved, immutable versions with their PDFs and checksums (spec §23). */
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
        return $table->paginated(false)
            ->modifyQueryUsing(fn ($query) => $query->with(['approver', 'preparer', 'documentVersion']))
            ->columns([
                TextColumn::make('version_number')->label('Version')->formatStateUsing(fn ($state) => "v{$state}")->weight('medium'),
                TextColumn::make('approved_at')->label('Approved')->dateTime('j M Y, H:i'),
                TextColumn::make('preparer.name')->label('Prepared by')->placeholder('—'),
                TextColumn::make('approver.name')->label('Approved by')->placeholder('—'),
                TextColumn::make('approval_note')->label('Note')->wrap()->placeholder('—'),
                TextColumn::make('change_summary')->label('Changes')->wrap()->placeholder('—'),
                TextColumn::make('snapshot_sha256')->label('Snapshot SHA-256')->limit(12)->tooltip(fn (ProposalVersion $r) => $r->snapshot_sha256)->fontFamily('mono')->toggleable(),
            ])
            ->recordActions([
                Action::make('pdf')->label('PDF')->icon(Heroicon::OutlinedArrowDownTray)
                    ->visible(fn (ProposalVersion $r) => $r->documentVersion !== null)
                    ->url(fn (ProposalVersion $r) => route('filament.admin.commercial-files.version', ['uuid' => $r->documentVersion->uuid]))->openUrlInNewTab(),
            ])
            ->emptyStateHeading('No approved versions yet');
    }
}
