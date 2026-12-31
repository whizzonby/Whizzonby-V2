<?php

namespace App\Filament\Resources\Commercial\Quotations\Pages;

use App\Filament\Crm\CrmUi;
use App\Filament\Resources\Commercial\Quotations\QuotationResource;
use App\Modules\Commercial\Models\Quotation;
use App\Modules\Commercial\QuotationWorkflow;
use Filament\Resources\Pages\EditRecord;

class EditQuotation extends EditRecord
{
    protected static string $resource = QuotationResource::class;

    protected function getHeaderActions(): array
    {
        return QuotationResource::workflowActions();
    }

    protected function getFormActions(): array
    {
        $record = $this->getRecord();

        return $record instanceof Quotation && $record->isEditable() ? parent::getFormActions() : [];
    }

    protected function afterSave(): void
    {
        $record = $this->getRecord();
        if ($record instanceof Quotation && $record->isEditable()) {
            app(QuotationWorkflow::class)->saveLines($record, CrmUi::user(), array_values((array) ($this->data['lines'] ?? [])));
        }
    }
}
