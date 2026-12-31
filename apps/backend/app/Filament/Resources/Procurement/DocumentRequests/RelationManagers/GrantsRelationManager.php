<?php

namespace App\Filament\Resources\Procurement\DocumentRequests\RelationManagers;

use App\Filament\Procurement\ProcurementUi;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\DocumentRequestService;
use App\Modules\Procurement\Models\AccessGrant;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

/**
 * Access grants issued for a request (spec §16): which version, to which address, until when,
 * how often used, and revocation. Tokens are never shown: only their hashes are stored.
 */
class GrantsRelationManager extends RelationManager
{
    protected static string $relationship = 'grants';

    protected static ?string $title = 'Access grants';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return ProcurementUi::can(Permission::RequestsView);
    }

    public function form(Schema $schema): Schema
    {
        return $schema;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('version.version_label')->label('Version'),
                TextColumn::make('recipient_email')->label('Recipient'),
                TextColumn::make('status')->badge()->state(fn (AccessGrant $g) => $g->status())
                    ->color(fn (string $state) => str_starts_with($state, 'Active') ? 'success' : 'gray'),
                TextColumn::make('expires_at')->label('Expires')->dateTime('j M Y, H:i'),
                TextColumn::make('download_count')->label('Downloads')
                    ->formatStateUsing(fn (int $state, AccessGrant $g) => $g->max_downloads ? "{$state} of {$g->max_downloads}" : (string) $state),
                IconColumn::make('requires_email_verification')->label('Email check')->boolean(),
                TextColumn::make('access_email_sent_at')->label('Link emailed')->dateTime('j M Y, H:i')->placeholder('Queued'),
                TextColumn::make('revocation_reason')->label('Revoked because')->placeholder('—')->wrap(),
            ])
            ->recordActions([
                Action::make('revokeGrant')->label('Revoke')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                    ->visible(fn (AccessGrant $record) => $record->revoked_at === null && ProcurementUi::can(Permission::RequestsDecide))
                    ->requiresConfirmation()
                    ->schema([Textarea::make('reason')->required()->maxLength(600)])
                    ->action(fn (AccessGrant $record, array $data, Component $livewire) => ProcurementUi::run(
                        fn () => app(DocumentRequestService::class)->revokeGrant($record, ProcurementUi::user(), (string) $data['reason']),
                        'Link revoked', $livewire)),
            ])
            ->emptyStateHeading('No access granted')
            ->emptyStateDescription('A secure link is issued when the request is approved.');
    }
}
