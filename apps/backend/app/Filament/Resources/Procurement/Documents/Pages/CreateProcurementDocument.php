<?php

namespace App\Filament\Resources\Procurement\Documents\Pages;

use App\Filament\Resources\Procurement\Documents\ProcurementDocumentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProcurementDocument extends CreateRecord
{
    protected static string $resource = ProcurementDocumentResource::class;
}
