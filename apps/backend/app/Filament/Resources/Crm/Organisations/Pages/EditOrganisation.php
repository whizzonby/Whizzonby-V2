<?php

namespace App\Filament\Resources\Crm\Organisations\Pages;

use App\Filament\Resources\Crm\Organisations\OrganisationResource;
use App\Modules\BusinessDevelopment\Models\Organisation;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditOrganisation extends EditRecord
{
    protected static string $resource = OrganisationResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make(), OrganisationResource::archiveAction(), OrganisationResource::mergeAction()];
    }

    protected function afterSave(): void
    {
        $record = $this->getRecord();
        if ($record instanceof Organisation) {
            $record->syncRelationshipTypes(array_values((array) ($this->data['relationship_types'] ?? [])));
        }
    }
}
