<?php

namespace App\Filament\Resources\Crm\Organisations\Pages;

use App\Filament\Resources\Crm\Organisations\OrganisationResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewOrganisation extends ViewRecord
{
    protected static string $resource = OrganisationResource::class;

    protected function getHeaderActions(): array
    {
        return [EditAction::make()];
    }
}
