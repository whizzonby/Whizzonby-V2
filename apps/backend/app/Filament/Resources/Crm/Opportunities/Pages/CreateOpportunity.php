<?php

namespace App\Filament\Resources\Crm\Opportunities\Pages;

use App\Filament\Crm\CrmUi;
use App\Filament\Resources\Crm\Opportunities\OpportunityResource;
use App\Modules\BusinessDevelopment\PipelineWorkflow;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateOpportunity extends CreateRecord
{
    protected static string $resource = OpportunityResource::class;

    /** Created through the workflow, so the initial stage history and checklist always exist. */
    protected function handleRecordCreation(array $data): Model
    {
        $services = (array) ($this->data['services'] ?? []);
        unset($data['services']);

        return app(PipelineWorkflow::class)->create(CrmUi::user(), $data, [], array_map('intval', $services));
    }

    protected function getRedirectUrl(): string
    {
        return OpportunityResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
