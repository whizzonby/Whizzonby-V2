<?php

namespace App\Filament\Resources\Procurement\DocumentRequests\Pages;

use App\Filament\Resources\Procurement\DocumentRequests\DocumentRequestResource;
use Filament\Resources\Pages\ListRecords;

class ListDocumentRequests extends ListRecords
{
    protected static string $resource = DocumentRequestResource::class;
}
