<?php

namespace App\Filament\Resources\Crm\Opportunities\Pages;

use App\Filament\Resources\Crm\Opportunities\OpportunityResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditOpportunity extends EditRecord
{
    protected static string $resource = OpportunityResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()];
    }
}
