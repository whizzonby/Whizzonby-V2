<?php

namespace App\Filament\Resources\Crm\Communications\Pages;

use App\Filament\Crm\CrmUi;
use App\Filament\Resources\Crm\Communications\CommunicationResource;
use App\Modules\BusinessDevelopment\CommunicationService;
use App\Modules\BusinessDevelopment\Models\Communication;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/** "New" records something that already happened. Nothing is sent from this page. */
class CreateCommunication extends CreateRecord
{
    protected static string $resource = CommunicationResource::class;

    protected static ?string $title = 'Record a communication';

    protected function handleRecordCreation(array $data): Model
    {
        return app(CommunicationService::class)->record(CrmUi::user(), $data);
    }

    protected function afterCreate(): void
    {
        $record = $this->getRecord();
        if ($record instanceof Communication) {
            CommunicationResource::syncAttachments($record, (array) ($this->data['attachment_ids'] ?? []));
        }
    }
}
