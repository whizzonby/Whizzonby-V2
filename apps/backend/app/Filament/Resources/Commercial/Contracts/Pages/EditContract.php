<?php

namespace App\Filament\Resources\Commercial\Contracts\Pages;

use App\Filament\Resources\Commercial\Contracts\ContractResource;
use App\Modules\Commercial\ContractWorkflow;
use App\Modules\Commercial\Models\Contract;
use Filament\Resources\Pages\EditRecord;

class EditContract extends EditRecord
{
    protected static string $resource = ContractResource::class;

    protected function getHeaderActions(): array
    {
        return ContractResource::workflowActions();
    }

    /** Dates and milestones drive reminders: re-sync after every save. */
    protected function afterSave(): void
    {
        $record = $this->getRecord();
        if ($record instanceof Contract) {
            app(ContractWorkflow::class)->syncDeadlines($record);
        }
    }
}
