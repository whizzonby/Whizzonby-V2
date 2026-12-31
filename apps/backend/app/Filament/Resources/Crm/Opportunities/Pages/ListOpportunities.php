<?php

namespace App\Filament\Resources\Crm\Opportunities\Pages;

use App\Filament\Resources\Crm\Opportunities\OpportunityResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListOpportunities extends ListRecords
{
    protected static string $resource = OpportunityResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
