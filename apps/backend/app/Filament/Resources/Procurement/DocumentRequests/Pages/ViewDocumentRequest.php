<?php

namespace App\Filament\Resources\Procurement\DocumentRequests\Pages;

use App\Filament\Resources\Procurement\DocumentRequests\DocumentRequestResource;
use Filament\Resources\Pages\ViewRecord;

class ViewDocumentRequest extends ViewRecord
{
    protected static string $resource = DocumentRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DocumentRequestResource::approveAction(),
            DocumentRequestResource::declineAction(),
            DocumentRequestResource::revokeAction(),
            DocumentRequestResource::handlingAction(),
        ];
    }
}
