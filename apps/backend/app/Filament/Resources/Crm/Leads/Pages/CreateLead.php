<?php

namespace App\Filament\Resources\Crm\Leads\Pages;

use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Modules\BusinessDevelopment\Models\Lead;
use Filament\Resources\Pages\CreateRecord;

class CreateLead extends CreateRecord
{
    protected static string $resource = LeadResource::class;

    protected function afterCreate(): void
    {
        $record = $this->getRecord();
        if ($record instanceof Lead) {
            LeadResource::afterCreated($record);
        }
    }

    protected function getRedirectUrl(): string
    {
        return LeadResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
