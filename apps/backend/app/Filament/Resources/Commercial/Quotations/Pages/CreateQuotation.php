<?php

namespace App\Filament\Resources\Commercial\Quotations\Pages;

use App\Filament\Crm\CrmUi;
use App\Filament\Resources\Commercial\Quotations\QuotationResource;
use App\Modules\Commercial\Models\Quotation;
use App\Modules\Commercial\QuotationWorkflow;
use Filament\Resources\Pages\CreateRecord;

class CreateQuotation extends CreateRecord
{
    protected static string $resource = QuotationResource::class;

    /** Lines are saved and priced by the workflow (decimal arithmetic, approved tax rates only). */
    protected function afterCreate(): void
    {
        $record = $this->getRecord();
        if ($record instanceof Quotation) {
            app(QuotationWorkflow::class)->saveLines($record, CrmUi::user(), array_values((array) ($this->data['lines'] ?? [])));
        }
    }

    protected function getRedirectUrl(): string
    {
        return QuotationResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
