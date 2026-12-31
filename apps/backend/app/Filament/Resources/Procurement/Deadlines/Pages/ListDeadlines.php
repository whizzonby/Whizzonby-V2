<?php

namespace App\Filament\Resources\Procurement\Deadlines\Pages;

use App\Filament\Resources\Procurement\Deadlines\DeadlineResource;
use Filament\Resources\Pages\ListRecords;

class ListDeadlines extends ListRecords
{
    protected static string $resource = DeadlineResource::class;
}
