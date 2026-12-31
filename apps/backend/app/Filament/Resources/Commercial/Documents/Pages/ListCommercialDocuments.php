<?php

namespace App\Filament\Resources\Commercial\Documents\Pages;

use App\Filament\Resources\Commercial\Documents\CommercialDocumentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCommercialDocuments extends ListRecords
{
    protected static string $resource = CommercialDocumentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
