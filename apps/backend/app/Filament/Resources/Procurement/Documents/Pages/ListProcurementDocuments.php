<?php

namespace App\Filament\Resources\Procurement\Documents\Pages;

use App\Filament\Resources\Procurement\Documents\ProcurementDocumentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProcurementDocuments extends ListRecords
{
    protected static string $resource = ProcurementDocumentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
