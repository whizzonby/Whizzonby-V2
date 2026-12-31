<?php

namespace App\Filament\Resources\Crm\Partnerships\Pages;

use App\Filament\Resources\Crm\Partnerships\PartnershipResource;
use App\Modules\BusinessDevelopment\Models\Partnership;
use App\Modules\BusinessDevelopment\PartnershipWorkflow;
use Filament\Resources\Pages\EditRecord;

class EditPartnership extends EditRecord
{
    protected static string $resource = PartnershipResource::class;

    protected function getHeaderActions(): array
    {
        return [PartnershipResource::moveAction(), PartnershipResource::activateAction()];
    }

    /** Keeps the review reminder in step with the review date. */
    protected function afterSave(): void
    {
        $record = $this->getRecord();
        if ($record instanceof Partnership) {
            app(PartnershipWorkflow::class)->syncReview($record);
        }
    }
}
