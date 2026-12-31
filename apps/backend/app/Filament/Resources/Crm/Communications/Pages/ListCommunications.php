<?php

namespace App\Filament\Resources\Crm\Communications\Pages;

use App\Filament\Resources\Crm\Communications\CommunicationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCommunications extends ListRecords
{
    protected static string $resource = CommunicationResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
