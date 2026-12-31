<?php

namespace App\Filament\Resources\Commercial\Contracts\Pages;

use App\Filament\Resources\Commercial\Contracts\ContractResource;
use App\Modules\Commercial\ContractWorkflow;
use App\Modules\Commercial\Models\Contract;
use Filament\Resources\Pages\CreateRecord;

class CreateContract extends CreateRecord
{
    protected static string $resource = ContractResource::class;

    protected function afterCreate(): void
    {
        $record = $this->getRecord();
        if ($record instanceof Contract) {
            app(ContractWorkflow::class)->syncDeadlines($record);
        }
    }

    protected function getRedirectUrl(): string
    {
        return ContractResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
