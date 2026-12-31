<?php

namespace App\Filament\Resources\Marketing\LandingPages\Pages;

use App\Filament\Resources\Marketing\LandingPages\LandingPageResource;
use Filament\Resources\Pages\EditRecord;

class EditLandingPage extends EditRecord
{
    protected static string $resource = LandingPageResource::class;

    protected function getHeaderActions(): array
    {
        return LandingPageResource::workflowActions();
    }
}
