<?php

namespace App\Filament\Resources\Crm\Contacts\Pages;

use App\Filament\Resources\Crm\Contacts\ContactResource;
use Filament\Resources\Pages\CreateRecord;

class CreateContact extends CreateRecord
{
    protected static string $resource = ContactResource::class;
}
