<?php

namespace App\Filament\Resources\Procurement\Opportunities\Pages;

use App\Filament\Crm\TenderPipelineAction;
use App\Filament\Resources\Procurement\Opportunities\OpportunityResource;
use Filament\Resources\Pages\EditRecord;

class EditOpportunity extends EditRecord
{
    protected static string $resource = OpportunityResource::class;

    protected function getHeaderActions(): array
    {
        return [...OpportunityResource::workflowActions(), TenderPipelineAction::make()];
    }
}
