<?php

namespace App\Filament\Resources\Procurement\Documents\Pages;

use App\Filament\Procurement\ProcurementUi;
use App\Filament\Resources\Procurement\Documents\ProcurementDocumentResource;
use App\Modules\Identity\Permission;
use App\Modules\Procurement\DocumentWorkflow;
use App\Modules\Procurement\Models\ProcurementDocument;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

/**
 * @property ProcurementDocument $record
 */
class EditProcurementDocument extends EditRecord
{
    protected static string $resource = ProcurementDocumentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('withdrawDocument')->label('Withdraw document')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                ->visible(fn () => $this->record->withdrawn_at === null && ProcurementUi::can(Permission::DocumentsPublish))
                ->requiresConfirmation()
                ->modalDescription('The document disappears from the public library at once, its approved and published versions are withdrawn, and every access link is revoked.')
                ->schema([Textarea::make('reason')->required()->maxLength(600)])
                ->action(fn (array $data) => ProcurementUi::run(
                    fn () => app(DocumentWorkflow::class)->withdrawDocument($this->record, ProcurementUi::user(), (string) $data['reason']),
                    'Document withdrawn', $this)),
            Action::make('reinstateDocument')->label('Reinstate')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                ->visible(fn () => $this->record->withdrawn_at !== null && ProcurementUi::can(Permission::DocumentsPublish))
                ->requiresConfirmation()
                ->modalDescription('The document can be used again. Its withdrawn versions stay withdrawn: upload, approve and publish a new version.')
                ->action(fn () => ProcurementUi::run(fn () => app(DocumentWorkflow::class)->reinstateDocument($this->record, ProcurementUi::user()), 'Document reinstated', $this)),
        ];
    }
}
