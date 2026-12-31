<?php

namespace App\Filament\Resources\Crm\Communications\Pages;

use App\Filament\Resources\Crm\Communications\CommunicationResource;
use App\Modules\BusinessDevelopment\Models\Communication;
use Filament\Resources\Pages\EditRecord;

class EditCommunication extends EditRecord
{
    protected static string $resource = CommunicationResource::class;

    protected function getHeaderActions(): array
    {
        return [CommunicationResource::queueAction()];
    }

    protected function afterSave(): void
    {
        $record = $this->getRecord();
        if ($record instanceof Communication) {
            CommunicationResource::syncAttachments($record, (array) ($this->data['attachment_ids'] ?? []));
        }
    }
}
