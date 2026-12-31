<?php

namespace App\Filament\Resources\Marketing\EmailCampaigns\Pages;

use App\Filament\Resources\Marketing\EmailCampaigns\EmailCampaignResource;
use Filament\Resources\Pages\EditRecord;

class EditEmailCampaign extends EditRecord
{
    protected static string $resource = EmailCampaignResource::class;

    protected function getHeaderActions(): array
    {
        return EmailCampaignResource::workflowActions();
    }
}
