<?php

namespace App\Filament\Resources\Crm\Leads\Pages;

use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Modules\BusinessDevelopment\Models\Lead;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewLead extends ViewRecord
{
    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [...LeadResource::workflowActions(), EditAction::make()->visible(fn (Lead $record) => $record->isOpen())];
    }
}
