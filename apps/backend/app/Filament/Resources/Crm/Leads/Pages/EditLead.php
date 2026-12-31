<?php

namespace App\Filament\Resources\Crm\Leads\Pages;

use App\Filament\Resources\Crm\Leads\LeadResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditLead extends EditRecord
{
    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make()];
    }
}
