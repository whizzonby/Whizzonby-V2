<?php

namespace App\Filament\Resources\Procurement\SupplierCredentials\Pages;

use App\Filament\Resources\Procurement\SupplierCredentials\SupplierCredentialResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSupplierCredentials extends ListRecords
{
    protected static string $resource = SupplierCredentialResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
