<?php

namespace App\Filament\Resources\Crm\Collaborations\Pages;

use App\Filament\Resources\Crm\Collaborations\CollaborationOpportunityResource;
use App\Filament\Resources\Crm\Opportunities\OpportunityResource;
use App\Modules\BusinessDevelopment\Models\CommercialOpportunity;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListCollaborationOpportunities extends ListRecords
{
    protected static string $resource = CollaborationOpportunityResource::class;

    protected function getHeaderActions(): array
    {
        return [Action::make('new')->label('New opportunity')->url(OpportunityResource::getUrl('create'))
            ->visible(fn () => auth()->user()?->can('create', CommercialOpportunity::class))];
    }
}
