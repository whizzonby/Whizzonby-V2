<?php

namespace App\Filament\Resources\Crm\Partnerships\Pages;

use App\Filament\Resources\Crm\Partnerships\PartnershipResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPartnerships extends ListRecords
{
    protected static string $resource = PartnershipResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
