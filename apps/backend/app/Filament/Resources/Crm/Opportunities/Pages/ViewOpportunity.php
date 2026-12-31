<?php

namespace App\Filament\Resources\Crm\Opportunities\Pages;

use App\Filament\Resources\Crm\Opportunities\OpportunityResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewOpportunity extends ViewRecord
{
    protected static string $resource = OpportunityResource::class;

    protected function getHeaderActions(): array
    {
        return [...OpportunityResource::workflowActions(), EditAction::make()];
    }
}
