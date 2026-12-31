<?php

namespace App\Filament\Resources\Procurement\CapabilityStatements\Pages;

use App\Filament\Resources\Procurement\CapabilityStatements\CapabilityStatementResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCapabilityStatements extends ListRecords
{
    protected static string $resource = CapabilityStatementResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
