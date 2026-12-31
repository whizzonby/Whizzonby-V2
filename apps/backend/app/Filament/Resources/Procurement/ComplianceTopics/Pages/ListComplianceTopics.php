<?php

namespace App\Filament\Resources\Procurement\ComplianceTopics\Pages;

use App\Filament\Resources\Procurement\ComplianceTopics\ComplianceTopicResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListComplianceTopics extends ListRecords
{
    protected static string $resource = ComplianceTopicResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
