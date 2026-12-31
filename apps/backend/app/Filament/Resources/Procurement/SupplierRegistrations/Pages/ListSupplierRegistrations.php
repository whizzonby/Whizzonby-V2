<?php

namespace App\Filament\Resources\Procurement\SupplierRegistrations\Pages;

use App\Filament\Resources\Procurement\SupplierRegistrations\SupplierRegistrationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSupplierRegistrations extends ListRecords
{
    protected static string $resource = SupplierRegistrationResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
