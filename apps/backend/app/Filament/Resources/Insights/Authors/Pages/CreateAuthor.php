<?php

namespace App\Filament\Resources\Insights\Authors\Pages;

use App\Filament\Resources\Insights\Authors\AuthorResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAuthor extends CreateRecord
{
    protected static string $resource = AuthorResource::class;
}
