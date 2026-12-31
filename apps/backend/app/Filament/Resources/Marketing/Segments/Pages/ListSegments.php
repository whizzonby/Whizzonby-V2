<?php

namespace App\Filament\Resources\Marketing\Segments\Pages;

use App\Filament\Resources\Marketing\Segments\SegmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSegments extends ListRecords
{
    protected static string $resource = SegmentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
