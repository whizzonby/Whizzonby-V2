<?php

namespace App\Filament\Resources\Procurement\CapabilityStatements\Pages;

use App\Filament\Resources\Procurement\CapabilityStatements\CapabilityStatementResource;
use Filament\Resources\Pages\EditRecord;

class EditCapabilityStatement extends EditRecord
{
    protected static string $resource = CapabilityStatementResource::class;

    protected function getHeaderActions(): array
    {
        return CapabilityStatementResource::workflowActions();
    }
}
