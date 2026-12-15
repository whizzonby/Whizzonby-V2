<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Portfolio\WorkflowActions;
use App\Filament\Resources\Projects\ProjectResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProjects extends ListRecords
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [WorkflowActions::portfolioPreview(), CreateAction::make()];
    }
}
