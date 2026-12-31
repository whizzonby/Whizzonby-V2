<?php

namespace App\Filament\Resources\Procurement\CapabilityStatements\RelationManagers;

use App\Filament\Procurement\ProcurementUi;
use App\Filament\Resources\Procurement\Documents\RelationManagers\VersionsRelationManager;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\Enums\VersionStatus;
use App\Modules\Procurement\Models\CapabilityStatementVersion;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Approved, generated versions: immutable PDFs with the snapshot of the data used. */
class StatementVersionsRelationManager extends RelationManager
{
    protected static string $relationship = 'versions';

    protected static ?string $title = 'Version history';

    public function form(Schema $schema): Schema
    {
        return $schema;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('version_label')->label('Version')->weight('medium'),
                TextColumn::make('created_at')->label('Generated')->dateTime('j M Y, H:i'),
                TextColumn::make('generator.name')->label('Approved by')->placeholder('—'),
                TextColumn::make('documentVersion.status')->label('Distribution')->badge()
                    ->formatStateUsing(fn (?VersionStatus $state) => $state?->label() ?? '—')
                    ->color(fn (?VersionStatus $state) => $state ? VersionsRelationManager::statusColor($state) : 'gray'),
                TextColumn::make('snapshot_sha256')->label('Snapshot SHA-256')->limit(12)->fontFamily('mono')->copyable(),
            ])
            ->recordActions([
                Action::make('download')->label('PDF')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->visible(fn (CapabilityStatementVersion $record) => $record->documentVersion !== null && ProcurementUi::can(Permission::DocumentsView))
                    ->url(fn (CapabilityStatementVersion $record) => route('filament.admin.procurement-files.version', ['uuid' => $record->documentVersion->uuid]))
                    ->openUrlInNewTab(),
                Action::make('snapshot')->label('Source data')->icon(Heroicon::OutlinedCircleStack)->color('gray')
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->schema(fn (CapabilityStatementVersion $record) => [
                        TextEntry::make('json')->hiddenLabel()->fontFamily('mono')->extraAttributes(['class' => 'whitespace-pre-wrap text-xs'])
                            ->state(json_encode($record->source_snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
                    ]),
            ])
            ->emptyStateHeading('No approved versions yet')
            ->emptyStateDescription('A version is generated and frozen each time the statement is approved.');
    }
}
