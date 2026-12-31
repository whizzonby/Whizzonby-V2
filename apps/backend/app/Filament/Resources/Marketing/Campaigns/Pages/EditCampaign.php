<?php

namespace App\Filament\Resources\Marketing\Campaigns\Pages;

use App\Filament\Resources\Marketing\Campaigns\CampaignResource;
use Filament\Resources\Pages\EditRecord;

class EditCampaign extends EditRecord
{
    protected static string $resource = CampaignResource::class;

    protected function getHeaderActions(): array
    {
        return CampaignResource::statusActions();
    }
}
