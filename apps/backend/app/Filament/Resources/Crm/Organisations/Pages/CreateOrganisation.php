<?php

namespace App\Filament\Resources\Crm\Organisations\Pages;

use App\Filament\Resources\Crm\Organisations\OrganisationResource;
use App\Modules\BusinessDevelopment\Models\Organisation;
use Filament\Resources\Pages\CreateRecord;

class CreateOrganisation extends CreateRecord
{
    protected static string $resource = OrganisationResource::class;

    /** Relationship types live in their own table (an organisation can have several). */
    protected function afterCreate(): void
    {
        $record = $this->getRecord();
        if ($record instanceof Organisation) {
            $record->syncRelationshipTypes(array_values((array) ($this->data['relationship_types'] ?? [])));
        }
    }

    protected function getRedirectUrl(): string
    {
        return OrganisationResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
