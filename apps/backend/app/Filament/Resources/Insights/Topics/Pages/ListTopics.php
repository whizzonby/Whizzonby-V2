<?php

namespace App\Filament\Resources\Insights\Topics\Pages;

use App\Filament\Resources\Insights\Topics\TopicResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTopics extends ListRecords
{
    protected static string $resource = TopicResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
